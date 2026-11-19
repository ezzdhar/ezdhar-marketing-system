<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A person on a client's team in one role. Attaching someone without a role (members()->attach
 * / sync) assigns them in their main per-client role.
 */
class ClientMember extends Pivot
{
    protected $table = 'client_user';

    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (ClientMember $member) {
            if (empty($member->role)) {
                $user = User::find($member->user_id);
                $role = collect($user?->roleList() ?? [])->first(fn (Role $r) => in_array($r, Role::clientRoles(), true));
                $member->role = ($role ?? Role::Moderator)->value;
            }
        });
    }
}
