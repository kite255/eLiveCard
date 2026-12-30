<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->boolean('show_public_target')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->dropColumn('show_public_target');
        });
    }
};
