<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('contribution_reminder_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_key')->unique();
            $table->string('language', 2);
            $table->dateTime('scheduled_at');
            $table->dateTime('expires_at');
            $table->string('status', 24)->default('scheduled');
            $table->unsignedBigInteger('last_recipient_id')->default(0);
            $table->unsignedBigInteger('max_recipient_id')->nullable();
            $table->unsignedInteger('queued_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
            $table->index(['contribution_campaign_id', 'scheduled_at'], 'contribution_reminder_campaign_date_idx');
        });
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->foreignId('contribution_reminder_schedule_id')->nullable();
            $table->foreign('contribution_reminder_schedule_id', 'contrib_msg_reminder_fk')
                ->references('id')->on('contribution_reminder_schedules')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->dropForeign('contrib_msg_reminder_fk');
            $table->dropColumn('contribution_reminder_schedule_id');
        });
        Schema::dropIfExists('contribution_reminder_schedules');
    }
};
