<?php

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\MessageTemplate;
use App\Models\SmsTemplate;
use App\Support\SmsSwahiliSpelling;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function (): void {
            MessageTemplate::query()->where('channel', 'sms')->lockForUpdate()->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $this->correct($row, 'content', $row->event_id);
                }
            });
            SmsTemplate::query()->lockForUpdate()->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $this->correct($row, 'message', $row->event_id);
                }
            });
            Event::query()->lockForUpdate()->chunkById(100, function ($events): void {
                foreach ($events as $event) {
                    $this->correct($event, 'welcome_sms_message', $event->id);
                    $old = $event->sms_template_overrides;
                    if (! is_array($old)) {
                        continue;
                    }
                    $new = array_map(static fn ($value) => is_string($value) ? SmsSwahiliSpelling::normalize($value) : $value, $old);
                    if ($new !== $old) {
                        AuditLog::record(action: 'sms.spelling_corrected', subject: $event, eventId: $event->id,
                            oldValues: ['sms_template_overrides' => $old], newValues: ['sms_template_overrides' => $new]);
                        $event->updateQuietly(['sms_template_overrides' => $new]);
                    }
                }
            });
        });
    }

    private function correct($row, string $field, ?int $eventId): void
    {
        $old = $row->{$field};
        if (! is_string($old)) {
            return;
        }
        $new = SmsSwahiliSpelling::normalize($old);
        if ($new === $old) {
            return;
        }
        AuditLog::record(action: 'sms.spelling_corrected', subject: $row, eventId: $eventId,
            oldValues: [$field => $old], newValues: [$field => $new]);
        $row->updateQuietly([$field => $new]);
    }

    public function down(): void
    {
        // Do not overwrite later edits or historical audit records.
    }
};
