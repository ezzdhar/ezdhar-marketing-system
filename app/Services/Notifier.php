<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;

/** In-app notifications. A dedupe key makes the same notice arrive only once per user. */
class Notifier
{
    /** @param User|iterable<User> $users */
    public function send(User|iterable $users, string $type, string $title, ?string $url = null, ?string $dedupeKey = null): void
    {
        $users = $users instanceof User ? [$users] : $users;
        $now = now();
        $rows = [];

        foreach ($users as $user) {
            if (! $user->active) {
                continue;
            }
            $rows[] = [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'url' => $url,
                'dedupe_key' => $dedupeKey,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows) {
            UserNotification::insertOrIgnore($rows);
        }
    }

    public function lead(): ?User
    {
        return User::where('role', 'lead')->first();
    }
}
