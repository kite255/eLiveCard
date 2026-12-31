<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('contribution_whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 64);
            $table->string('name', 255);
            $table->string('language_code', 20);
            $table->string('meta_id', 64);
            $table->string('business_account_id', 64);
            $table->unsignedTinyInteger('body_parameters');
            $table->string('button_base_url')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->unique(['business_account_id', 'slot', 'name', 'language_code'], 'contribution_wa_template_identity');
        });
        Schema::create('contribution_whatsapp_defaults', function (Blueprint $table) {
            $table->string('slot', 64)->primary();
            $table->foreignId('template_id')->constrained('contribution_whatsapp_templates')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('contribution_campaigns', function (Blueprint $table) {
            $table->json('whatsapp_template_overrides')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contribution_campaigns', fn (Blueprint $table) => $table->dropColumn('whatsapp_template_overrides'));
        Schema::dropIfExists('contribution_whatsapp_defaults');
        Schema::dropIfExists('contribution_whatsapp_templates');
    }
};
