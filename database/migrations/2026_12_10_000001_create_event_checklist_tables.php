<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('item_key', 100);
            $table->string('category', 80);
            $table->string('phase', 30)->default('pre_event');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('verification_type', 20)->default('manual');
            $table->string('status', 30)->default('pending');
            $table->string('priority', 20)->default('normal');
            $table->boolean('is_required')->default(true);
            $table->boolean('is_custom')->default(false);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['event_id', 'item_key']);
            $table->index(['event_id', 'phase', 'status']);
            $table->index(['event_id', 'category', 'sort_order']);
            $table->index(['assigned_to', 'status']);
        });

        Schema::create('event_checklist_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_checklist_item_id')
                ->constrained('event_checklist_items')
                ->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->string('action', 50);
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['event_checklist_item_id', 'created_at'], 'event_checklist_log_history_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_checklist_logs');
        Schema::dropIfExists('event_checklist_items');
    }
};
