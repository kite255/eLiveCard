<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->boolean('require_public_otp')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->dropColumn('require_public_otp');
        });
    }
};
