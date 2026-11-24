<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The Developer's account (Yousef), production only. Temporary password: he must change it
 * on first login. Skipped if the email already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! app()->isProduction() || DB::table('users')->where('email', 'joo@ezdhar.com')->exists()) {
            return;
        }

        $id = DB::table('users')->insertGetId([
            'name' => 'Yousef',
            'email' => 'joo@ezdhar.com',
            'password' => Hash::make('Ezdhar-Dev-2026'),
            'active' => true,
            'must_change_password' => true,
            'is_owner' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert(['user_id' => $id, 'role' => 'developer']);
    }

    public function down(): void
    {
        // Leave the account: it may have work and history by now.
    }
};
