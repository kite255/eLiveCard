<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_event_sms', function (Blueprint $table): void {
            $table->string('send_mode', 16)->default('normal');
        });

        // Include cancelled authorizations: historical intent is immutable.
        DB::table('scheduled_event_sms')->whereIn('id', function ($query): void {
            $query->select('r.schedule_id')->from('scheduled_event_sms_recipients as r')
                ->join('scheduled_sms_resend_authorizations as a', 'a.recipient_id', '=', 'r.id');
        })->update(['send_mode' => 'resend']);
    }

    public function down(): void
    {
        Schema::table('scheduled_event_sms', function (Blueprint $table): void {
            $table->dropColumn('send_mode');
        });
    }
};
