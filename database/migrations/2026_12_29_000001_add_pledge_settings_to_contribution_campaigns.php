<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->unsignedBigInteger('target_amount')->nullable();
            $table->boolean('minimum_pledge_enabled')->default(false);
            $table->unsignedBigInteger('minimum_pledge_amount')->nullable();
            $table->boolean('quick_pledge_amounts_enabled')->default(false);
            $table->json('quick_pledge_amounts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->dropColumn([
                'target_amount',
                'minimum_pledge_enabled',
                'minimum_pledge_amount',
                'quick_pledge_amounts_enabled',
                'quick_pledge_amounts',
            ]);
        });
    }
};
