<?php

namespace Tests\Feature;

use App\Models\MessageTemplate;
use App\Support\WhatsAppStagingRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WhatsAppRegistryIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_reply_contract_and_location_payload_parser(): void
    {
        config()->set('whatsapp_templates.invitation.buttons', ['QUICK_REPLY', 'QUICK_REPLY', 'QUICK_REPLY']);
        config()->set('whatsapp_templates.invitation.url', null);
        $definition = config('whatsapp_templates.invitation');
        $template = ['status' => 'APPROVED', 'components' => [
            ['type' => 'HEADER', 'format' => 'IMAGE'],
            ['type' => 'BODY', 'text' => '{{1}} {{2}} {{3}} {{4}} {{5}}'],
            ['type' => 'BUTTONS', 'buttons' => array_map(fn ($type) => ['type' => $type], $definition['buttons'])],
        ]];
        $this->assertSame('Compatible', app(\App\Console\Commands\VerifyWhatsAppTemplates::class)->checkComponents($template, $definition));
        $controller = app(\App\Http\Controllers\WhatsAppWebhookController::class);
        $parser = new \ReflectionMethod($controller, 'parseReplyPayload');
        $this->assertSame(['action' => 'location', 'short_code' => 'ABC123'], $parser->invoke($controller, 'location:ABC123'));
        $this->assertSame(['action' => 'rsvp_attending', 'short_code' => 'ABC123'], $parser->invoke($controller, 'rsvp_attending:ABC123'));
    }

    public function test_registration_is_idempotent_and_preserves_existing_templates(): void
    {
        $this->app->instance('env', 'staging');
        config()->set([
            'services.whatsapp.business_account_id' => '123',
            'services.whatsapp.access_token' => 'fake-token',
            'services.whatsapp.api_version' => 'v23.0',
        ]);

        $existing = MessageTemplate::create([
            'channel' => 'whatsapp', 'type' => 'invitation', 'name' => 'Existing',
            'content' => 'Original text', 'status' => 'active',
            'whatsapp_template_name' => 'event_invitation_en', 'whatsapp_language_code' => 'en',
        ]);

        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            foreach (config('whatsapp_templates') as $expected) {
                if (($query['name'] ?? null) !== $expected['name']) {
                    continue;
                }
                $text = implode(' ', array_map(fn ($i) => '{{'.$i.'}}', range(1, count($expected['body_fields']))));
                $buttons = array_map(fn ($type) => ['type' => $type], $expected['buttons']);
                if (isset($expected['url'])) {
                    $buttons[2]['url'] = $expected['url'];
                }
                return Http::response(['data' => [[
                    'name' => $expected['name'], 'language' => $expected['language'], 'status' => 'APPROVED',
                    'components' => [
                        ['type' => 'HEADER', 'format' => 'IMAGE'],
                        ['type' => 'BODY', 'text' => $text],
                        ['type' => 'BUTTONS', 'buttons' => $buttons],
                    ],
                ]]]);
            }
            return Http::response([], 400);
        });

        $this->assertSame(0, Artisan::call('whatsapp:register-templates'));
        $this->assertSame(0, Artisan::call('whatsapp:register-templates'));
        $this->assertSame('Original text', $existing->fresh()->content);
        foreach (['invitation', 'contribution'] as $purpose) {
            $this->assertSame(1, MessageTemplate::query()->whereNull('event_id')
                ->where('type', $purpose)
                ->where('whatsapp_template_name', config("whatsapp_templates.{$purpose}.name"))
                ->where('whatsapp_language_code', config("whatsapp_templates.{$purpose}.language"))
                ->where('status', 'active')->count());
        }
    }

    public function test_failed_meta_verification_does_not_register_templates(): void
    {
        $this->app->instance('env', 'staging');
        config()->set([
            'services.whatsapp.business_account_id' => '123',
            'services.whatsapp.access_token' => 'fake-token',
            'services.whatsapp.api_version' => 'v23.0',
        ]);
        Http::fake(['*' => Http::response([], 400)]);
        $before = MessageTemplate::count();
        $this->assertSame(1, Artisan::call('whatsapp:register-templates'));
        $this->assertSame($before, MessageTemplate::count());
    }

    public function test_production_registration_requires_explicit_force(): void
    {
        $this->app->instance('env', 'production');
        Http::fake();
        $before = MessageTemplate::count();
        $this->assertSame(1, Artisan::call('whatsapp:register-templates'));
        $this->assertSame($before, MessageTemplate::count());
        Http::assertNothingSent();
    }

    public function test_production_force_still_requires_successful_verification(): void
    {
        $this->app->instance('env', 'production');
        config()->set([
            'services.whatsapp.business_account_id' => '123',
            'services.whatsapp.access_token' => 'fake-token',
            'services.whatsapp.api_version' => 'v23.0',
        ]);
        Http::fake(['*' => Http::response([], 400)]);
        $before = MessageTemplate::count();
        $this->assertSame(1, Artisan::call('whatsapp:register-templates', ['--force' => true]));
        $this->assertSame($before, MessageTemplate::count());
    }

    public function test_staging_only_allows_configured_recipient(): void
    {
        $this->app->instance('env', 'staging');
        config()->set('services.whatsapp.test_phone', '255754123456');
        WhatsAppStagingRecipient::ensureAllowed('+255754123456');
        $this->expectException(RuntimeException::class);
        WhatsAppStagingRecipient::ensureAllowed('255754123457');
    }

    public function test_staging_fails_closed_when_test_recipient_is_missing(): void
    {
        $this->app->instance('env', 'staging');
        config()->set('services.whatsapp.test_phone', null);
        $this->expectException(RuntimeException::class);
        WhatsAppStagingRecipient::ensureAllowed('255754123456');
    }
}
