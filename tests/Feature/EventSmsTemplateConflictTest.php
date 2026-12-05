<?php

namespace Tests\Feature;

use App\Filament\Resources\MessageTemplateResource;
use App\Models\Event;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EventSmsTemplateConflictTest extends TestCase
{
    use RefreshDatabase;

    public function test_conflicting_active_standard_sms_template_is_rejected(): void
    {
        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'SMS conflict test',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);

        $data = [
            'event_id' => $event->id, 'channel' => 'sms', 'type' => 'invitation',
            'name' => 'Invitation', 'status' => 'active', 'content' => 'Test #NAME#',
        ];
        $template = MessageTemplate::query()->create($data);

        MessageTemplateResource::validateActiveSmsTemplate($data, $template->id);
        MessageTemplateResource::validateActiveSmsTemplate(array_replace($data, ['status' => 'inactive']));
        MessageTemplateResource::validateActiveSmsTemplate(array_replace($data, ['channel' => 'whatsapp']));
        $this->expectException(ValidationException::class);
        MessageTemplateResource::validateActiveSmsTemplate($data);
    }
}
