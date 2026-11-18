<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Creative;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What an employee still has open, so the Lead can hand it to someone else before
 * deactivating the account:
 *  - clients where they are the only active Admin / only active Moderator
 *  - an Admin's unfinished creatives (draft / awaiting approval / needs edits)
 */
class EmployeeWorkload
{
    public function __construct(private Notifier $notifier, private CreativeWorkflow $workflow) {}

    /** @return list<string> Human-readable lines describing open work. */
    public function openItems(User $user): array
    {
        if ($user->isLead()) {
            return [];
        }

        $lines = $this->soleClients($user)
            ->map(fn (Client $c) => ($user->isAdmin() ? 'الأدمن الوحيد على العميل ' : 'المودريتور الوحيد على العميل ').$c->name)
            ->values()
            ->all();

        if ($user->isAdmin()) {
            $open = Creative::where('admin_id', $user->id)->unfinished()->count();
            if ($open) {
                $lines[] = $open === 1 ? 'كرييتف واحد لسه ما خلصش' : $open.' كرييتفس لسه ما خلصوش';
            }
        }

        return $lines;
    }

    public function hasOpenWork(User $user): bool
    {
        return $this->openItems($user) !== [];
    }

    /** Active employees with the same role who can take over the work. */
    public function candidates(User $user)
    {
        return User::where('role', $user->role->value)->active()->whereKeyNot($user->id)->orderBy('name')->get();
    }

    /**
     * Hand everything over: $to joins every active client $from is on, and takes $from's
     * unfinished creatives. $from stays listed on the clients until deactivated.
     *
     * @return array{clients:int, creatives:int}
     */
    public function reassign(User $from, User $to, User $by): array
    {
        if ($from->is($to) || $from->role !== $to->role || ! $to->active || $from->isLead()) {
            throw new InvalidArgumentException('Work can only move to another active employee with the same role.');
        }

        return DB::transaction(function () use ($from, $to, $by) {
            $clients = Client::active()->whereHas('members', fn ($q) => $q->whereKey($from->id))->get();
            $joined = 0;
            foreach ($clients as $client) {
                if (! $client->members()->whereKey($to->id)->exists()) {
                    $client->members()->attach($to->id);
                    $joined++;
                }
            }

            $creatives = $from->isAdmin()
                ? Creative::where('admin_id', $from->id)->unfinished()->get()
                : collect();
            foreach ($creatives as $creative) {
                $creative->update(['admin_id' => $to->id]);
                $this->workflow->log($creative, $by, 'reassigned', $creative->status, $creative->status, 'من '.$from->name.' إلى '.$to->name);
            }

            if ($joined || $creatives->isNotEmpty()) {
                $parts = array_filter([
                    $joined ? 'اتضافلك '.$joined.' عميل' : null,
                    $creatives->isNotEmpty() ? 'اتنقلك '.$creatives->count().' كرييتف' : null,
                ]);
                $this->notifier->send($to, 'work_reassigned', implode(' و', $parts).' كانوا مع '.$from->name, route('clients.index'));
            }

            return ['clients' => $joined, 'creatives' => $creatives->count()];
        });
    }

    private function soleClients(User $user)
    {
        $role = $user->role->value;

        return Client::active()
            ->whereHas('members', fn ($q) => $q->whereKey($user->id))
            ->withCount(['members as same_role_count' => fn ($q) => $q->where('role', $role)->where('active', true)])
            ->get()
            ->filter(fn (Client $c) => $c->same_role_count <= 1);
    }
}
