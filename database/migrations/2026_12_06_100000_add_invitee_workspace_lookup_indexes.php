<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'invitees' => ['invitees_event_created_id_idx' => ['event_id', 'created_at', 'id']],
        'sms_logs' => ['sms_logs_invite_delivery_idx' => ['event_id', 'invitee_id', 'sms_type', 'id']],
        'message_logs' => ['message_logs_invite_delivery_idx' => ['event_id', 'invitee_id', 'channel', 'type', 'id']],
        'whatsapp_template_sends' => ['wa_claim_invite_generation_idx' => ['event_id', 'invitee_id', 'phone_generation', 'id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $indexes) {
            foreach ($indexes as $index => $columns) {
                if (! Schema::hasIndex($name, $index)) {
                    Schema::table($name, fn (Blueprint $table) => $table->index($columns, $index));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => $indexes) {
            foreach ($indexes as $index => $columns) {
                if (Schema::hasIndex($name, $index)) {
                    Schema::table($name, fn (Blueprint $table) => $table->dropIndex($index));
                }
            }
        }
    }
};
