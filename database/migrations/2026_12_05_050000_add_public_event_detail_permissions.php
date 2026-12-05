<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->boolean('public_show_contact')->default(false);
            $table->boolean('public_show_program')->default(false);
            $table->boolean('public_show_welcome')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn(['public_show_contact', 'public_show_program', 'public_show_welcome']);
        });
    }
};
