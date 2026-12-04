<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_reminder_sms_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invitee_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 40);
            $table->timestamps();
            $table->unique(['event_id', 'invitee_id', 'purpose'], 'event_reminder_sms_claim_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_reminder_sms_claims');
    }
};
