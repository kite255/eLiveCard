<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->string('registration_mode', 16)->default('private');
            $table->string('public_registration_token', 48)->nullable()->unique();
            $table->text('public_payment_instructions')->nullable();
        });
        Schema::table('contribution_recipients', function (Blueprint $table): void {
            $table->timestamp('public_registered_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
        });
        Schema::create('contribution_public_payment_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_campaign_id')->constrained('contribution_campaigns', 'id', 'public_claim_campaign_fk')->restrictOnDelete();
            $table->foreignId('contribution_recipient_id')->constrained('contribution_recipients', 'id', 'public_claim_recipient_fk')->restrictOnDelete();
            $table->uuid('request_key')->unique();
            $table->unsignedBigInteger('amount');
            $table->string('method', 32);
            $table->date('payment_date');
            $table->string('reference', 100)->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('contribution_payment_id')->nullable()->constrained('contribution_payments', 'id', 'public_claim_payment_fk')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['contribution_campaign_id', 'status'], 'public_claim_campaign_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_public_payment_claims');
        Schema::table('contribution_recipients', function (Blueprint $table): void {
            $table->dropColumn(['public_registered_at', 'phone_verified_at']);
        });
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->dropUnique(['public_registration_token']);
            $table->dropColumn(['registration_mode', 'public_registration_token', 'public_payment_instructions']);
        });
    }
};
