<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gate_officer_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('gate_name', 100)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->text('token');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::table('check_ins', function (Blueprint $table): void {
            $table->foreignId('gate_officer_link_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['event_id', 'gate_officer_link_id', 'status', 'id'], 'check_ins_officer_history_index');
        });
    }

    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table): void {
            $table->dropIndex('check_ins_officer_history_index');
            $table->dropConstrainedForeignId('gate_officer_link_id');
        });
        Schema::dropIfExists('gate_officer_links');
    }
};
