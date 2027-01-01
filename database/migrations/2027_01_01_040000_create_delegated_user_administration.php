<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delegated_staff_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administrator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('staff_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (['event' => 'events', 'campaign' => 'contribution_campaigns'] as $scope => $resource) {
            Schema::create("user_admin_{$scope}_delegations", function (Blueprint $table) use ($scope, $resource): void {
                $table->id();
                $table->foreignId('administrator_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('scope_id')->constrained($resource)->cascadeOnDelete();
                $table->string('permission', 100);
                $table->timestamps();
                $table->unique(['administrator_id', 'scope_id', 'permission'], "user_admin_{$scope}_delegation_unique");
            });
        }

        Schema::create('user_administration_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('target_id');
            $table->string('action', 40);
            $table->json('details')->nullable();
            $table->timestamp('created_at');
            $table->index(['target_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_administration_changes');
        Schema::dropIfExists('user_admin_campaign_delegations');
        Schema::dropIfExists('user_admin_event_delegations');
        Schema::dropIfExists('delegated_staff_accounts');
    }
};
