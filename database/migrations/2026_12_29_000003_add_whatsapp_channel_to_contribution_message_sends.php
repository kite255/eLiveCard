<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->string('channel', 16)->default('sms');
            $table->string('template_name')->nullable();
            $table->string('template_language', 12)->nullable();
            $table->string('provider_sender_id')->nullable();
            $table->index(['channel', 'provider_message_id'], 'contribution_message_provider_idx');
        });
    }

    public function down(): void
    {
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->dropIndex('contribution_message_provider_idx');
            $table->dropColumn(['channel', 'template_name', 'template_language', 'provider_sender_id']);
        });
    }
};
