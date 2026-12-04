<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_event_sms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_key')->unique();
            $table->string('purpose', 40);
            $table->string('audience', 40);
            $table->text('message');
            $table->timestampTz('scheduled_at');
            $table->string('status', 30)->default('scheduled');
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
            $table->index(['event_id', 'status']);
        });

        Schema::create('scheduled_event_sms_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('schedule_id')->constrained('scheduled_event_sms')->cascadeOnDelete();
            $table->foreignId('invitee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone_snapshot', 40);
            $table->unsignedBigInteger('phone_generation')->default(0);
            $table->string('status', 30)->default('pending');
            $table->string('provider_message_id')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestamps();
            $table->unique(['schedule_id', 'invitee_id'], 'scheduled_sms_unique_recipient');
            $table->unique(['schedule_id', 'phone_snapshot'], 'scheduled_sms_unique_phone');
            $table->index(['schedule_id', 'status'], 'scheduled_sms_recipient_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_event_sms_recipients');
        Schema::dropIfExists('scheduled_event_sms');
    }
};
