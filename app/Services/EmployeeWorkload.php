<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;

/**
 * What an employee still has open, so the Lead can hand it to someone else before
 * deactivating the account.
 *
 * Phase 2: clients where they are the only Admin / only Moderator.
 * Phase 3 adds the Admin's unfinished creatives (draft / awaiting approval / needs edits).
 */
class EmployeeWorkload
{
    /** @return list<string> Human-readable lines describing open work. */
    public function openItems(User $user): array
    {
        if ($user->isLead()) {
            return [];
        }

        $role = $user->role->value;

        return Client::active()
            ->whereHas('members', fn ($q) => $q->whereKey($user->id))
            ->withCount(['members as same_role_count' => fn ($q) => $q->where('role', $role)->where('active', true)])
            ->get()
            ->filter(fn (Client $c) => $c->same_role_count <= 1)
            ->map(fn (Client $c) => ($user->isAdmin() ? 'الأدمن الوحيد على العميل ' : 'المودريتور الوحيد على العميل ').$c->name)
            ->values()
            ->all();
    }

    public function hasOpenWork(User $user): bool
    {
        return $this->openItems($user) !== [];
    }
}
