<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->string('payment_verification_mode', 16)->default('direct');
        });
        Schema::create('contribution_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('contribution_recipient_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('method', 32);
            $table->date('payment_date');
            $table->string('reference', 100)->nullable();
            $table->string('reference_key', 64)->nullable();
            $table->uuid('request_key')->unique();
            $table->string('status', 16)->default('pending');
            $table->boolean('requires_separate_approval')->default(false);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['contribution_campaign_id', 'method', 'reference_key'], 'contribution_payment_reference_unique');
            $table->index(['contribution_recipient_id', 'status']);
            $table->index(['contribution_campaign_id', 'status', 'payment_date'], 'contribution_payments_reporting_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_payments');
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->dropColumn('payment_verification_mode');
        });
    }
};
