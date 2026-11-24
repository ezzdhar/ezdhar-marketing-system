<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Content;
use App\Models\Design;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What an employee still has open in each of their roles, so the Lead can hand it to
 * someone with the same role before deactivating the account or taking the role away:
 *  - Moderator: clients where they are the only active Moderator
 *  - Designer: contents the Lead gave them whose design isn't approved yet, and their designs
 *    not approved yet (awaiting approval / needs edits)
 *  - Content Creator: their contents not approved yet (requested / awaiting / needs edits)
 *  - Team Leader: being the last active Team Leader.
 */
class EmployeeWorkload
{
    public function __construct(private Notifier $notifier, private CreativeWorkflow $workflow, private DesignWorkflow $designs) {}

    /**
     * @param  Role|null  $role  only this role; null = every role the user holds
     * @return list<string> Human-readable lines describing open work.
     */
    public function openItems(User $user, ?Role $role = null): array
    {
        $lines = [];
        foreach ($role ? [$role] : $user->roleList() as $r) {
            foreach ($this->linesFor($user, $r) as $line) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /** @return list<Role> roles in which the user has open work */
    public function openRoles(User $user): array
    {
        return array_values(array_filter($user->roleList(), fn (Role $r) => $this->linesFor($user, $r) !== []));
    }

    public function hasOpenWork(User $user, ?Role $role = null): bool
    {
        return $this->openItems($user, $role) !== [];
    }

    /** Active people with this role who can take over the user's work in it. */
    public function candidates(User $user, Role $role): Collection
    {
        return User::withRole($role)->active()->whereKeyNot($user->id)->orderBy('name')->get();
    }

    /**
     * Hand over the user's work in one role: $to joins (in that role) every active client
     * $from is on in that role, and takes $from's open contents (Content Creator) or open designs
     * and contents to design (Designer). $from stays listed on those clients until deactivated or the role is removed.
     *
     * @return array{clients:int, creatives:int, designs:int}
     */
    public function reassign(User $from, User $to, User $by, ?Role $role = null): array
    {
        $role ??= $from->role;
        if ($from->is($to) || ! $from->hasRole($role) || ! $to->hasRole($role) || ! $to->active || $role === Role::Lead) {
            throw new InvalidArgumentException('Work can only move to another active employee with the same role.');
        }

        return DB::transaction(function () use ($from, $to, $by, $role) {
            $clients = Client::active()->whereHas('members', fn ($q) => $q->whereKey($from->id)->where('client_user.role', $role->value))->get();
            $joined = 0;
            foreach ($clients as $client) {
                if (! $client->membersAs($role)->whereKey($to->id)->exists()) {
                    $client->members()->attach($to->id, ['role' => $role->value]);
                    $joined++;
                }
            }

            $creatives = collect();

            $designs = $role === Role::Designer ? Design::where('designer_id', $from->id)->open()->get() : collect();
            foreach ($designs as $design) {
                $design->update(['designer_id' => $to->id]);
                $this->designs->log($design, $by, 'reassigned', 'من '.$from->name.' إلى '.$to->name);
            }

            $taken = $role === Role::Designer ? $this->designWork($from)->get() : collect();
            foreach ($taken as $content) {
                $content->update(['designer_id' => $to->id, 'claimed_at' => now()]);
                app(ContentWorkflow::class)->log($content, $by, 'reassigned', 'من '.$from->name.' إلى '.$to->name);
            }
            $contents = $role === Role::ContentCreator ? Content::where('writer_id', $from->id)->open()->get() : collect();
            foreach ($contents as $content) {
                $content->update(['writer_id' => $to->id]);
                app(ContentWorkflow::class)->log($content, $by, 'reassigned', 'من '.$from->name.' إلى '.$to->name);
            }
            $designs = $designs->concat($taken->filter(fn ($c) => ! $designs->contains('content_id', $c->id)));

            // Standalone tasks follow the user's main role.
            $tasks = $role === $from->roleList()[0] ? \App\Models\Task::where('user_id', $from->id)->where('status', '!=', \App\Models\Task::DONE)->get() : collect();
            foreach ($tasks as $task) {
                $task->update(['user_id' => $to->id]);
                app(TaskWorkflow::class)->log($task, $by, 'reassigned', 'من '.$from->name.' إلى '.$to->name);
            }

            if ($joined || $creatives->isNotEmpty() || $designs->isNotEmpty() || $contents->isNotEmpty() || $tasks->isNotEmpty()) {
                $parts = array_filter([
                    $joined ? 'اتضافلك '.$joined.' عميل كـ'.$role->arabicLabel() : null,
                    $creatives->isNotEmpty() ? 'اتنقلك '.$creatives->count().' كرييتف' : null,
                    $designs->isNotEmpty() ? 'اتنقلك '.$designs->count().' ديزاين' : null,
                    $contents->isNotEmpty() ? 'اتنقلك '.$contents->count().' كونتنت' : null,
                    $tasks->isNotEmpty() ? 'اتنقلك '.$tasks->count().' تاسك' : null,
                ]);
                $this->notifier->send($to, 'work_reassigned', implode(' و', $parts).' كانوا مع '.$from->name, route(match ($role) { Role::Designer => 'designs.index', Role::ContentCreator => 'contents.index', default => 'clients.index' }));
            }

            return ['clients' => $joined, 'creatives' => $creatives->count(), 'designs' => $designs->count(), 'contents' => $contents->count(), 'tasks' => $tasks->count()];
        });
    }

    /** Take a role away: drop the user's client assignments in it, then the role itself. */
    public function removeRole(User $user, Role $role): void
    {
        DB::transaction(function () use ($user, $role) {
            DB::table('client_user')->where('user_id', $user->id)->where('role', $role->value)->delete();
            $user->syncRoles(array_filter($user->roleList(), fn (Role $r) => $r !== $role));
        });
    }

    /** @return list<string> */
    private function linesFor(User $user, Role $role): array
    {
        if ($role === Role::Lead) {
            $others = User::withRole(Role::Lead)->active()->whereKeyNot($user->id)->exists();

            return $others ? [] : ['الـ Team Leader الوحيد النشط'];
        }

        $label = $role->arabicLabel();
        $lines = $role === Role::Moderator
            ? $this->soleClients($user, $role)->map(fn (Client $c) => 'ال'.$label.' الوحيد على العميل '.$c->name)->values()->all()
            : [];

        if ($role === Role::Designer && ($open = Design::where('designer_id', $user->id)->open()->count())) {
            $lines[] = $open === 1 ? 'ديزاين واحد لسه ما اتوافقش عليه' : $open.' ديزاينات لسه ما اتوافقش عليها';
        }
        if ($role === Role::Designer && ($taken = $this->takenContents($user)->count())) {
            $lines[] = $taken === 1 ? 'كونتنت واحد عليه ولسه ما رفعش الديزاين' : $taken.' كونتنت عليه ولسه ما رفعش ديزاينهم';
        }
        if ($role === ($user->roleList()[0] ?? null) && ($open = \App\Models\Task::where('user_id', $user->id)->where('status', '!=', \App\Models\Task::DONE)->count())) {
            $lines[] = $open === 1 ? 'تاسك منفصل واحد لسه ما خلصش' : $open.' تاسكات منفصلة لسه ما خلصتش';
        }
        if ($role === Role::ContentCreator && ($open = Content::where('writer_id', $user->id)->open()->count())) {
            $lines[] = $open === 1 ? 'كونتنت واحد لسه ما اتوافقش عليه (أو مطلوب يكتبه)' : $open.' كونتنت لسه ما اتوافقش عليهم (أو مطلوب يكتبهم)';
        }

        return $lines;
    }

    private function takenContents(User $user)
    {
        return Content::where('designer_id', $user->id)->where('status', \App\Enums\ContentStatus::Approved->value)->whereDoesntHave('design');
    }

    /** Contents given to the Designer whose design isn't approved yet: they move with the open designs. */
    private function designWork(User $user)
    {
        return Content::designWorkOf($user);
    }

    private function soleClients(User $user, Role $role): Collection
    {
        return Client::active()
            ->whereHas('members', fn ($q) => $q->whereKey($user->id)->where('client_user.role', $role->value))
            ->withCount(['members as same_role_count' => fn ($q) => $q->where('client_user.role', $role->value)->where('active', true)])
            ->get()
            ->filter(fn (Client $c) => $c->same_role_count <= 1);
    }
}
