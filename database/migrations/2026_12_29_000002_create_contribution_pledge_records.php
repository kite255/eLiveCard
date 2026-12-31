<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            $table->string('mode', 16)->default('cards');
            $table->string('template_image')->nullable()->change();
        });
        Schema::table('contribution_recipients', function (Blueprint $table): void {
            $table->string('pledge_token_hash', 64)->nullable()->unique();
        });
        Schema::create('contribution_pledges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_recipient_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('source', 16);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['contribution_recipient_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_pledges');
        Schema::table('contribution_recipients', function (Blueprint $table): void {
            $table->dropUnique(['pledge_token_hash']);
            $table->dropColumn('pledge_token_hash');
        });
        Schema::table('contribution_campaigns', function (Blueprint $table): void {
            // Keep template_image nullable: pledge-only records may not have a template.
            $table->dropColumn('mode');
        });
    }
};
