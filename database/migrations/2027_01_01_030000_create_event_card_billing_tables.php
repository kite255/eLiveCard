<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_card_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('pricing_mode', 20);
            $table->unsignedBigInteger('unit_price')->default(0);
            $table->unsignedBigInteger('package_price')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('agreed_amount');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('event_card_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_card_order_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('method', 30);
            $table->date('payment_date');
            $table->string('reference', 150)->nullable();
            $table->uuid('request_key')->unique();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['payment_date']);
        });

        Schema::create('event_card_order_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_card_order_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_card_order_changes');
        Schema::dropIfExists('event_card_payments');
        Schema::dropIfExists('event_card_orders');
    }
};
