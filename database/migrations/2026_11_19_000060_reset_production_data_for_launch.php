<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * One-off, production only, asked for by the product owner on 2026-11-19: start the team on a
 * clean system. Deletes every client and everything about them, all employee accounts, history,
 * notifications, sessions and cache. Keeps only the Team Leader account
 * kholoudmahmoud121@gmail.com (with its current password) and the platforms list.
 * Runs once (it is a migration); does nothing anywhere but production.
 */
return new class extends Migration
{
    private const KEEP = 'kholoudmahmoud121@gmail.com';

    public function up(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $keep = DB::table('users')->where('email', self::KEEP)->value('id');
        if (! $keep) {
            Log::warning('reset_production_data_for_launch: '.self::KEEP.' not found, nothing deleted.');

            return;
        }

        $truncate = [
            'content_events', 'design_events', 'creative_events',
            'creatives', 'contents', 'designs',
            'slots', 'client_plans', 'client_platform', 'client_user', 'clients',
            'user_notifications', 'sessions', 'cache', 'cache_locks',
            'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
        ];

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($truncate as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                }
            }
            DB::table('user_roles')->where('user_id', '!=', $keep)->delete();
            DB::table('users')->where('id', '!=', $keep)->delete();
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // The Team Leader stays a Team Leader only, active.
        DB::table('user_roles')->where('user_id', $keep)->delete();
        DB::table('user_roles')->insert(['user_id' => $keep, 'role' => 'lead']);
        DB::table('users')->where('id', $keep)->update(['active' => true, 'remember_token' => null]);

        Log::info('reset_production_data_for_launch: done, kept '.self::KEEP.'.');
    }

    public function down(): void
    {
        // Deleted data can't come back.
    }
};
