<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An employee can hold several roles (user_roles), and is assigned to each client per role
 * (client_user.role): e.g. Admin on one client and Moderator on another. Existing users keep
 * their single role, and their client assignments keep that role.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->primary(['user_id', 'role']);
            $table->index('role');
        });

        DB::table('user_roles')->insertUsing(['user_id', 'role'], DB::table('users')->select('id', 'role'));

        // client_user: (client, user) → (client, user, role).
        Schema::create('client_user_new', function (Blueprint $table) {
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->primary(['client_id', 'user_id', 'role']);
            $table->index(['user_id', 'role']);
        });
        DB::table('client_user_new')->insertUsing(
            ['client_id', 'user_id', 'role'],
            DB::table('client_user')->join('users', 'users.id', '=', 'client_user.user_id')
                ->where('users.role', '!=', 'lead')
                ->select('client_user.client_id', 'client_user.user_id', 'users.role'),
        );
        Schema::drop('client_user');
        Schema::rename('client_user_new', 'client_user');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('admin')->index()->after('password');
        });
        foreach (DB::table('user_roles')->orderByRaw("case role when 'lead' then 0 when 'admin' then 1 when 'moderator' then 2 else 3 end")->get() as $row) {
            DB::table('users')->where('id', $row->user_id)->where('role', 'admin')->update(['role' => $row->role]);
        }

        Schema::create('client_user_old', function (Blueprint $table) {
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['client_id', 'user_id']);
        });
        DB::table('client_user_old')->insertUsing(['client_id', 'user_id'], DB::table('client_user')->select('client_id', 'user_id')->distinct());
        Schema::drop('client_user');
        Schema::rename('client_user_old', 'client_user');
        Schema::drop('user_roles');
    }
};
