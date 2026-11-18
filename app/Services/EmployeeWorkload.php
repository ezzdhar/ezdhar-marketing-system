<?php

namespace App\Services;

use App\Models\User;

/**
 * What an employee still has open, so the Lead can hand it to someone else before
 * deactivating the account.
 *
 * Phase 1 has no clients or creatives yet, so this always reports nothing open.
 * Phase 2 adds client assignments; phase 3 adds the Admin's unfinished creatives
 * (draft / awaiting approval / needs edits) and the reassign action.
 */
class EmployeeWorkload
{
    /** @return list<string> Human-readable lines describing open work. */
    public function openItems(User $user): array
    {
        return [];
    }

    public function hasOpenWork(User $user): bool
    {
        return $this->openItems($user) !== [];
    }
}
