<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('contribution_recipients', function (Blueprint $table): void {
            $table->text('pledge_token_secret')->nullable();
        });
        Schema::create('contribution_message_sends', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_recipient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribution_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_key');
            $table->string('kind', 40);
            $table->string('language', 2);
            $table->string('phone', 32);
            $table->string('status', 32)->default('queued');
            $table->string('provider_message_id')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['contribution_recipient_id', 'request_key'], 'contribution_message_request_unique');
            $table->index(['contribution_campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_message_sends');
        Schema::table('contribution_recipients', fn (Blueprint $table) => $table->dropColumn('pledge_token_secret'));
    }
};
