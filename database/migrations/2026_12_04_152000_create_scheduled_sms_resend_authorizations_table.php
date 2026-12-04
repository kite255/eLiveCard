<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_sms_resend_authorizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('prior_sms_log_id')->unique()->constrained('sms_logs')->restrictOnDelete();
            $table->foreignId('recipient_id')->unique()->constrained('scheduled_event_sms_recipients')->restrictOnDelete();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->string('status', 30)->default('authorized');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_sms_resend_authorizations');
    }
};
