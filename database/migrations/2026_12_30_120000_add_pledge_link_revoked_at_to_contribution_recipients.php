<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_recipients', function (Blueprint $table): void {
            $table->timestamp('pledge_link_revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contribution_recipients', function (Blueprint $table): void {
            $table->dropColumn('pledge_link_revoked_at');
        });
    }
};
