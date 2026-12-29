<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\ContributionWhatsAppTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class ContributionWhatsAppTemplateRegistry
{
    public static function slots(): array
    {
        $slots = ['card' => 'Contribution card'];
        foreach (ContributionMessageSend::kinds() as $kind => $label) {
            foreach (['sw' => 'Kiswahili', 'en' => 'English'] as $language => $translation) {
                $slots[$kind.'_'.$language] = $label.' ('.$translation.')';
            }
        }
        return $slots;
    }

    public static function administrator(?User $user): bool
    {
        return (bool) ($user?->is_active && $user->isSuperAdmin());
    }

    private static function account(): string
    {
        return (string) config('services.whatsapp.business_account_id');
    }

    public static function options(string $slot): array
    {
        return ContributionWhatsAppTemplate::query()->where('slot', $slot)
            ->where('business_account_id', self::account())->orderBy('name')->get()
            ->mapWithKeys(fn ($row) => [$row->id => $row->name.' ('.$row->language_code.')'])->all();
    }

    public static function assignment(ContributionCampaign $campaign, string $slot): ?ContributionWhatsAppTemplate
    {
        $id = $campaign->whatsapp_template_overrides[$slot] ?? DB::table('contribution_whatsapp_defaults')->where('slot', $slot)->value('template_id');
        return $id === null ? null : self::requireCompatible($id, $slot);
    }

    public static function hasDefault(string $slot): bool
    {
        return DB::table('contribution_whatsapp_defaults')->where('slot', $slot)->exists();
    }

    public static function defaultLabel(string $slot): string
    {
        $id = DB::table('contribution_whatsapp_defaults')->where('slot', $slot)->value('template_id');
        if ($id !== null) {
            $row = ContributionWhatsAppTemplate::query()->whereKey($id)->where('slot', $slot)
                ->where('business_account_id', self::account())->first();
            return $row ? $row->name.' ('.$row->language_code.')' : 'Unavailable for this account';
        }
        if ($slot === 'card') {
            return WhatsAppPurposeRouter::enabled()
                ? config('whatsapp_templates.contribution.name').' ('.config('whatsapp_templates.contribution.language').')'
                : 'Existing campaign card template';
        }
        $language = substr($slot, -2);
        $kind = substr($slot, 0, -3);
        return config("contribution_messaging.whatsapp_templates.{$kind}.{$language}") ?: 'Not configured';
    }

    public static function validateOverrides(ContributionCampaign $campaign): void
    {
        if (! $campaign->isDirty('whatsapp_template_overrides')) {
            return;
        }
        $values = $campaign->whatsapp_template_overrides ?? [];
        if (! is_array($values)) {
            self::reject('Invalid campaign template assignments.');
        }
        $normalized = [];
        foreach ($values as $slot => $id) {
            if (! array_key_exists($slot, self::slots())) {
                self::reject('Unknown template purpose.');
            }
            if ($id === null || $id === '') {
                continue;
            }
            if ((! is_int($id) && ! is_string($id)) || ! ctype_digit((string) $id)) {
                self::reject('Invalid campaign template selection.');
            }
            $normalized[$slot] = self::requireCompatible($id, $slot)->id;
        }
        $campaign->whatsapp_template_overrides = $normalized ?: null;
    }

    private static function requireCompatible(int|string $id, string $slot): ContributionWhatsAppTemplate
    {
        $row = ContributionWhatsAppTemplate::query()->whereKey($id)->where('slot', $slot)
            ->where('business_account_id', self::account())->first();
        if (! $row || self::account() === '') {
            self::reject('The assigned WhatsApp template is unavailable for this purpose or account.');
        }
        return $row;
    }

    public function register(User $actor, string $slot, string $name, string $language): ContributionWhatsAppTemplate
    {
        abort_unless(self::administrator($actor->fresh()), 403);
        if (! isset(self::slots()[$slot]) || ! preg_match('/^[a-z0-9_]{1,255}$/D', $name)
            || ! preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/D', $language)
            || ($slot !== 'card' && substr($slot, -2) !== substr($language, 0, 2))) {
            self::reject('Choose a valid template purpose, name and language.');
        }
        $account = self::account();
        $version = (string) config('services.whatsapp.api_version');
        $token = (string) config('services.whatsapp.access_token');
        if (! ctype_digit($account) || ! preg_match('/^v[0-9]+\.[0-9]+$/D', $version) || $token === '') {
            self::reject('Configure the WhatsApp Business Account ID and template management access token first.');
        }
        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(10)->timeout(20)
                ->get('https://graph.facebook.com/'.$version.'/'.$account.'/message_templates', [
                    'name' => $name, 'fields' => 'id,name,language,status,components', 'limit' => 100,
                ]);
        } catch (\Throwable) {
            self::reject('Meta template verification is temporarily unavailable.');
        }
        $matches = collect($response->json('data', []))->filter(fn ($item) => is_array($item)
            && ($item['name'] ?? null) === $name && ($item['language'] ?? null) === $language);
        if (! $response->successful() || $matches->count() !== 1 || ($matches->first()['status'] ?? null) !== 'APPROVED') {
            self::reject('Meta did not return exactly one approved template with this name and language.');
        }
        $meta = $matches->first();
        if (! ctype_digit((string) ($meta['id'] ?? ''))) {
            self::reject('Meta did not return a valid template identifier.');
        }
        [$count, $base] = self::layout($slot, $meta['components'] ?? []);
        $row = ContributionWhatsAppTemplate::firstOrCreate(
            ['slot' => $slot, 'name' => $name, 'language_code' => $language, 'business_account_id' => $account],
            ['meta_id' => (string) $meta['id'], 'body_parameters' => $count,
                'button_base_url' => $base, 'created_by' => $actor->id, 'verified_at' => now()]
        );
        if ($row->business_account_id !== $account || $row->meta_id !== (string) $meta['id']
            || $row->body_parameters !== $count || $row->button_base_url !== $base) {
            self::reject('An existing registration has a different account or layout. Use a new approved template name.');
        }
        $row->forceFill(['verified_at' => now()])->save();
        AuditLogService::record(action: 'contribution.whatsapp_template_verified', subject: $row,
            description: 'Contribution WhatsApp template verified with Meta.', userId: $actor->id);
        return $row;
    }

    private static function layout(string $slot, array $components): array
    {
        $parts = collect($components)->groupBy('type');
        if ($parts->keys()->diff(['HEADER', 'BODY', 'FOOTER', 'BUTTONS'])->isNotEmpty()
            || $parts->contains(fn ($items) => $items->count() !== 1) || ! $parts->has('BODY')) {
            self::reject('Unsupported WhatsApp template components.');
        }
        $body = $parts->get('BODY')->first();
        $text = (string) ($body['text'] ?? '');
        preg_match_all('/\{\{([1-9][0-9]*)\}\}/', $text, $matches);
        $numbers = array_values(array_unique(array_map('intval', $matches[1])));
        $count = count($numbers);
        if (($count && $numbers !== range(1, $count)) || str_contains(preg_replace('/\{\{[1-9][0-9]*\}\}/', '', $text), '{{')) {
            self::reject('Use ordered positional body variables only.');
        }
        $header = $parts->get('HEADER')?->first();
        $buttonComponent = $parts->get('BUTTONS')?->first();
        $buttons = $buttonComponent['buttons'] ?? [];
        $pledge = str_starts_with($slot, 'pledge_request_');
        $image = $pledge || $slot === 'card';
        if (($image && ($header['format'] ?? null) !== 'IMAGE') || (! $image && $header !== null)
            || ($slot === 'card' ? ! in_array($count, [0, 1], true) : $count !== ($pledge ? 2 : 3))) {
            self::reject('Template header or body parameter count does not match this purpose.');
        }
        if (! $pledge) {
            if ($parts->has('BUTTONS')) {
                self::reject('This purpose does not support buttons.');
            }
            return [$count, null];
        }
        if (count($buttons) !== 1 || ($buttons[0]['type'] ?? null) !== 'URL'
            || ! preg_match('#^(https://[A-Za-z0-9.-]+/p/)\{\{1\}\}$#D', (string) ($buttons[0]['url'] ?? ''), $match)) {
            self::reject('Pledge requests require one dynamic URL button ending in /p/{{1}}.');
        }
        return [$count, $match[1]];
    }

    public function setDefault(User $actor, ContributionWhatsAppTemplate $template): void
    {
        abort_unless(self::administrator($actor->fresh()), 403);
        $template = self::requireCompatible($template->id, $template->slot);
        DB::transaction(function () use ($actor, $template): void {
            DB::table('contribution_whatsapp_defaults')->upsert([[
                'slot' => $template->slot, 'template_id' => $template->id, 'updated_by' => $actor->id,
                'created_at' => now(), 'updated_at' => now(),
            ]], ['slot'], ['template_id', 'updated_by', 'updated_at']);
            AuditLogService::record(action: 'contribution.whatsapp_default_changed', subject: $template,
                description: 'System default contribution WhatsApp template changed.', metadata: ['slot' => $template->slot], userId: $actor->id);
        });
    }

    public function clearDefault(User $actor, ContributionWhatsAppTemplate $template): void
    {
        abort_unless(self::administrator($actor->fresh()), 403);
        DB::transaction(function () use ($actor, $template): void {
            if (DB::table('contribution_whatsapp_defaults')->where('slot', $template->slot)->where('template_id', $template->id)->delete()) {
                AuditLogService::record(action: 'contribution.whatsapp_default_cleared', subject: $template,
                    description: 'System default restored to existing configuration.', userId: $actor->id);
            }
        });
    }

    private static function reject(string $message): never
    {
        throw ValidationException::withMessages(['name' => $message]);
    }
}
