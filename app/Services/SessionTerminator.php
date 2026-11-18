<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Ends every active session of a user (after a password reset or deactivation). */
class SessionTerminator
{
    public function forUser(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        $user->forceFill(['remember_token' => null])->saveQuietly();
    }
}
