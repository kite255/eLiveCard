<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['event' => 'events', 'campaign' => 'contribution_campaigns'] as $scope => $resource) {
            Schema::create("user_{$scope}_permissions", function (Blueprint $table) use ($resource, $scope): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('scope_id')->constrained($resource)->cascadeOnDelete();
                $table->string('permission', 100);
                $table->timestamp('expires_at')->nullable();
                $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['user_id', 'scope_id', 'permission'], "user_{$scope}_permission_unique");
            });
        }

        Schema::create('user_permission_changes', function (Blueprint $table): void {
            $table->id();
            // Keep audit identifiers even if the account or resource is later removed.
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('user_id');
            $table->string('scope', 20);
            $table->unsignedBigInteger('scope_id');
            $table->string('permission', 100);
            $table->string('action', 20);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permission_changes');
        Schema::dropIfExists('user_campaign_permissions');
        Schema::dropIfExists('user_event_permissions');
    }
};
