<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->boolean('sms_enabled')->default(true);
            $table->boolean('invitation_sms_enabled')->default(true);
            // Null preserves legacy thank-you behavior until explicitly configured.
            $table->boolean('thank_you_sms_enabled')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn(['sms_enabled', 'invitation_sms_enabled', 'thank_you_sms_enabled']);
        });
    }
};
