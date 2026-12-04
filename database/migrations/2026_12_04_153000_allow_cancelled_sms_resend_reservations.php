<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // PostgreSQL and SQLite both support partial unique indexes.
        // Keep historical cancelled reservations without blocking a new
        // authorization for a message that was never submitted.
        DB::statement("CREATE UNIQUE INDEX scheduled_sms_active_prior_log_unique ON scheduled_sms_resend_authorizations (prior_sms_log_id) WHERE status <> 'cancelled'");

        // Laravel's original unique index/constraint differs by driver.
        \Illuminate\Support\Facades\Schema::table('scheduled_sms_resend_authorizations', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->dropUnique('scheduled_sms_resend_authorizations_prior_sms_log_id_unique');
        });
    }

    public function down(): void
    {
        // Fail safely if multiple historical reservations now exist.
        \Illuminate\Support\Facades\Schema::table('scheduled_sms_resend_authorizations', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->unique('prior_sms_log_id');
        });
        DB::statement('DROP INDEX scheduled_sms_active_prior_log_unique');
    }
};
