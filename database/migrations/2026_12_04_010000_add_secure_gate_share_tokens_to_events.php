<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->string('gate_share_token_hash', 64)->nullable()->unique();
            $table->text('gate_share_token_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropUnique(['gate_share_token_hash']);
            $table->dropColumn(['gate_share_token_hash', 'gate_share_token_encrypted']);
        });
    }
};
