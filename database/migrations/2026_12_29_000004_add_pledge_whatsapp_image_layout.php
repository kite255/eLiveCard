<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->string('pledge_whatsapp_image')->nullable();
        });
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->string('template_layout', 24)->nullable();
            $table->string('button_base_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->dropColumn(['template_layout', 'button_base_url']);
        });
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->dropColumn('pledge_whatsapp_image');
        });
    }
};
