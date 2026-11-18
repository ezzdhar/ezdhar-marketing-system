<?php

namespace App\Services;

use App\Enums\CreativeStatus;
use App\Models\Client;
use App\Models\Creative;
use App\Models\Slot;
use Carbon\CarbonImmutable;

/**
 * Month progress and status for a client. Computed, never stored.
 *
 * Headline = published / planned (extras don't count). The bar also shows approved,
 * awaiting approval, and empty (no creative yet, a draft, or sent back for edits).
 * Status:
 *  new      – the client has no creatives at all yet
 *  complete – every planned day this month is published
 *  late     – a past planned day is not published
 *  active   – anything else
 */
class ClientProgress
{
    public const STATUSES = [
        'new' => ['جديد', 'danger'],
        'active' => ['شغال', 'info'],
        'late' => ['متأخر', 'warning'],
        'complete' => ['مكتمل', 'success'],
    ];

    public function __construct(private PlanScheduler $scheduler) {}

    /** @return array{planned:int, published:int, approved:int, awaiting:int, empty:int, percent:int, status:string, late:int, extras:int} */
    public function forMonth(Client $client, ?CarbonImmutable $month = null): array
    {
        $month = ($month ?? PlanScheduler::currentMonth())->startOfMonth();
        $this->scheduler->ensureMonth($client, $month);

        $slots = Slot::where('client_id', $client->id)->where('month', $month->toDateString())
            ->with('creative:id,slot_id,status')->get();
        $today = PlanScheduler::today();

        $statusOf = fn (Slot $s) => $s->creative?->status;
        $count = fn (CreativeStatus $st) => $slots->filter(fn (Slot $s) => $statusOf($s) === $st)->count();

        $planned = $slots->count();
        $published = $count(CreativeStatus::Published);
        $approved = $count(CreativeStatus::Approved);
        $awaiting = $count(CreativeStatus::AwaitingApproval);
        $late = $slots->filter(fn (Slot $s) => $s->date->lt($today) && $statusOf($s) !== CreativeStatus::Published)->count();
        $hasCreatives = Creative::where('client_id', $client->id)->exists();

        $status = match (true) {
            ! $hasCreatives => 'new',
            $planned > 0 && $published === $planned => 'complete',
            $late > 0 => 'late',
            default => 'active',
        };

        return [
            'planned' => $planned,
            'published' => $published,
            'approved' => $approved,
            'awaiting' => $awaiting,
            'empty' => max(0, $planned - $published - $approved - $awaiting),
            'percent' => $planned ? (int) round($published * 100 / $planned) : 0,
            'status' => $status,
            'late' => $late,
            'extras' => Creative::where('client_id', $client->id)->whereNull('slot_id')->forMonth($month)->count(),
        ];
    }
}
