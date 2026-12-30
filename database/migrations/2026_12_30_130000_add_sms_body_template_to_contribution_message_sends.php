<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->text('sms_body_template')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contribution_message_sends', function (Blueprint $table): void {
            $table->dropColumn('sms_body_template');
        });
    }
};
