<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribution_campaign_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contribution_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 32);
            $table->boolean('is_active')->default(true);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['contribution_campaign_id', 'user_id'], 'contribution_campaign_member_unique');
            $table->index(['user_id', 'is_active', 'role'], 'contribution_campaign_member_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_campaign_members');
    }
};
