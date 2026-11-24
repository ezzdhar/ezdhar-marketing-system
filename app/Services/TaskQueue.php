<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\CreativeStatus;
use App\Enums\DesignStatus;
use App\Enums\Role;
use App\Models\Content;
use App\Models\Creative;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Each employee's queue of work, in the order the Lead decides, and the lock: an employee can
 * only work on the first item.
 *
 * Items (keys):
 *   write:ID    Content Creator — a content the Lead asked for, or one sent back for edits
 *   design:ID   Designer — a content given to them with no design yet, or its design sent back
 *   publish:ID  Moderator — an approved creative of their clients
 *   task:ID     anyone — a standalone task from the Lead
 *
 * Order: whatever came back for edits first (automatically), then the Lead's order
 * (task_orders), then the rest by date. Writing on empty plan days is not in the queue.
 */
class TaskQueue
{
    public const KINDS = [
        'write' => ['كونتنت', 'notebook-pen'],
        'design' => ['ديزاين', 'palette'],
        'publish' => ['نشر', 'send'],
        'task' => ['تاسك', 'list-todo'],
    ];

    /**
     * @return Collection<int, array{key: string, kind: string, id: int, title: string, client: ?string,
     *   date: ?CarbonImmutable, returned: bool, reason: ?string, action: string, url: string, position: ?int}>
     */
    public function items(User $user): Collection
    {
        $items = collect();

        if ($user->hasRole(Role::ContentCreator)) {
            Content::where('writer_id', $user->id)
                ->whereIn('status', [ContentStatus::Requested->value, ContentStatus::NeedsEdits->value])
                ->whereHas('client', fn ($q) => $q->active())
                ->with('client:id,name')->get()
                ->each(function (Content $c) use ($items) {
                    $back = $c->status === ContentStatus::NeedsEdits;
                    $items->push($this->item('write', $c->id, $c->title, $c->client->name, $c->date, $back, $back ? $c->rejection_reason : $c->brief,
                        $back ? 'عدّل الكونتنت' : 'اكتب الكونتنت المطلوب',
                        route('contents.index', ['client' => $c->client_id, 'month' => $c->date->format('Y-m'), 'content' => $c->id])));
                });
        }

        if ($user->hasRole(Role::Designer)) {
            Content::designWorkOf($user)
                ->where(fn ($q) => $q->whereDoesntHave('design')->orWhereHas('design', fn ($d) => $d->where('status', DesignStatus::NeedsEdits->value)))
                ->whereHas('client', fn ($q) => $q->active())
                ->with(['client:id,name', 'design:id,content_id,status,rejection_reason'])->get()
                ->each(function (Content $c) use ($items) {
                    $back = $c->design?->status === DesignStatus::NeedsEdits;
                    $items->push($this->item('design', $c->id, $c->title, $c->client->name, $c->date, $back, $back ? $c->design->rejection_reason : null,
                        $back ? 'عدّل الديزاين' : 'ارفع '.$c->type->label(),
                        route('designs.index', ['month' => $c->date->format('Y-m'), 'content' => $c->id])));
                });
        }

        if ($user->hasRole(Role::Moderator)) {
            Creative::where('status', CreativeStatus::Approved->value)
                ->whereHas('client', fn ($q) => $q->active()->assignedTo($user, Role::Moderator))
                ->with('client:id,name')->get()
                ->each(fn (Creative $c) => $items->push($this->item('publish', $c->id, $c->title, $c->client->name, $c->date, false, null,
                    'انشره على كل المنصات', route('publishing.index', ['creative' => $c->id]))));
        }

        Task::where('user_id', $user->id)->where('status', Task::OPEN)->with('client:id,name')->get()
            ->each(fn (Task $t) => $items->push($this->item('task', $t->id, $t->title, $t->client?->name, $t->due_date, $t->return_reason !== null, $t->return_reason,
                'تاسك منفصل', route('tasks.index', ['task' => $t->id]))));

        $positions = DB::table('task_orders')->where('user_id', $user->id)->pluck('position', 'item');

        return $items
            ->map(fn ($i) => $i + ['position' => isset($positions[$i['key']]) ? (int) $positions[$i['key']] : null])
            ->sort(fn ($a, $b) => [
                $a['returned'] ? 0 : 1, $a['position'] ?? PHP_INT_MAX, $a['date']?->toDateString() ?? '9999', $a['key'],
            ] <=> [
                $b['returned'] ? 0 : 1, $b['position'] ?? PHP_INT_MAX, $b['date']?->toDateString() ?? '9999', $b['key'],
            ])
            ->values();
    }

    /** The key of the item the employee may work on now, or null if the queue is empty. */
    public function nextKey(User $user): ?string
    {
        return $this->items($user)->first()['key'] ?? null;
    }

    /** May $user work on $key now? Anything that isn't in their queue is free. */
    public function isNext(User $user, string $key, ?Collection $items = null): bool
    {
        $items ??= $this->items($user);
        if (! $items->contains('key', $key)) {
            return true;
        }

        return $items->first()['key'] === $key;
    }

    /** Refuse unless $key is the first item of $user's queue (or not in it). */
    public function assertNext(User $user, string $key): void
    {
        $items = $this->items($user);
        if (! $this->isNext($user, $key, $items)) {
            $first = $items->first();
            throw ValidationException::withMessages([
                'queue' => 'لسه مش عليه الدور. خلّص الأول "'.$first['title'].'"'.($first['client'] ? ' ('.$first['client'].')' : '').'، ده اللي عليه الدور.',
            ]);
        }
    }

    /** The Lead sets the order of the employee's queue (keys first to last). */
    public function reorder(User $employee, array $keys, User $by): void
    {
        abort_unless($by->isLead(), 403);
        $current = $this->items($employee)->pluck('key');
        $keys = array_values(array_unique(array_filter($keys, fn ($k) => $current->contains($k))));
        foreach ($current as $key) {
            if (! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        DB::transaction(function () use ($employee, $keys) {
            DB::table('task_orders')->where('user_id', $employee->id)->delete();
            $now = now();
            DB::table('task_orders')->insert(array_map(fn ($key, $i) => ['user_id' => $employee->id, 'item' => $key, 'position' => $i + 1, 'updated_at' => $now], $keys, array_keys($keys)));
        });
    }

    /** Move one item: 'top', 'up' or 'down'. */
    public function move(User $employee, string $key, string $direction, User $by): void
    {
        $keys = $this->items($employee)->pluck('key')->all();
        $i = array_search($key, $keys, true);
        abort_if($i === false, 404);

        $to = match ($direction) {
            'top' => 0,
            'up' => max(0, $i - 1),
            'down' => min(count($keys) - 1, $i + 1),
            default => $i,
        };
        array_splice($keys, $i, 1);
        array_splice($keys, $to, 0, [$key]);
        $this->reorder($employee, $keys, $by);

        if ($to === 0 && $i !== 0) {
            app(Notifier::class)->send($employee, 'queue_changed', 'الـ Team Leader غيّر ترتيب تاسكاتك. اللي عليه الدور دلوقتي: "'.$this->items($employee)->first()['title'].'"', route('tasks.index'));
        }
    }

    private function item(string $kind, int $id, string $title, ?string $client, ?CarbonImmutable $date, bool $returned, ?string $reason, string $action, string $url): array
    {
        return ['key' => $kind.':'.$id, 'kind' => $kind, 'id' => $id, 'title' => $title, 'client' => $client, 'date' => $date, 'returned' => $returned, 'reason' => $reason, 'action' => $action, 'url' => $url];
    }
}
