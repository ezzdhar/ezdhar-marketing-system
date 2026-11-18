<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Slot;
use Carbon\CarbonImmutable;

/**
 * Month progress and status for a client. Computed, never stored.
 *
 * Headline = published / planned. Status:
 *  new      – no creatives yet
 *  complete – every planned day published
 *  late     – a past planned day is not published
 *  active   – anything else
 *
 * Phase 2 has no creatives yet, so the creative counts are zero; phase 3 fills them in.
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

    /** @return array{planned:int, published:int, approved:int, awaiting:int, empty:int, percent:int, status:string, late:int} */
    public function forMonth(Client $client, ?CarbonImmutable $month = null): array
    {
        $month = ($month ?? PlanScheduler::currentMonth())->startOfMonth();
        $this->scheduler->ensureMonth($client, $month);

        $slots = Slot::where('client_id', $client->id)->where('month', $month->toDateString())->get();
        $today = PlanScheduler::today();

        $planned = $slots->count();
        $published = 0;
        $approved = 0;
        $awaiting = 0;
        $hasCreatives = false;
        $late = $slots->filter(fn (Slot $s) => $s->date->lt($today))->count(); // none are published yet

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
        ];
    }
}
