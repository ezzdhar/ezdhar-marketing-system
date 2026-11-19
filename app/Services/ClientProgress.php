<?php

namespace App\Services;

use App\Enums\CreativeStatus;
use App\Models\Client;
use App\Models\Creative;
use App\Models\Slot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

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
        return $this->forClients(collect([$client]), $month)[$client->id];
    }

    /**
     * Progress of many clients with a fixed number of queries (lists and the dashboard),
     * instead of several queries per client.
     *
     * @param  Collection<int, Client>  $clients  with `plans` loaded
     * @return array<int, array> client id => forMonth() array
     */
    public function forClients(Collection $clients, ?CarbonImmutable $month = null): array
    {
        $month = ($month ?? PlanScheduler::currentMonth())->startOfMonth();
        if ($clients->isEmpty()) {
            return [];
        }
        $ids = $clients->pluck('id')->all();

        // Make sure this month's slots exist, looking up the existing ones in one query.
        $existing = Slot::whereIn('client_id', $ids)->where('month', $month->toDateString())
            ->get(['client_id', 'date'])->groupBy('client_id');
        foreach ($clients as $client) {
            $this->scheduler->ensureMonth($client, $month, ($existing[$client->id] ?? collect())->map(fn ($s) => $s->date->toDateString())->all());
        }

        $slots = Slot::whereIn('client_id', $ids)->where('month', $month->toDateString())
            ->with('creative:id,slot_id,status')->get()->groupBy('client_id');
        $withCreatives = Creative::whereIn('client_id', $ids)->distinct()->pluck('client_id')->flip();
        $extras = Creative::whereIn('client_id', $ids)->whereNull('slot_id')->forMonth($month)
            ->selectRaw('client_id, count(*) as n')->groupBy('client_id')->pluck('n', 'client_id');

        $out = [];
        foreach ($clients as $client) {
            $out[$client->id] = $this->compute($slots[$client->id] ?? collect(), $withCreatives->has($client->id), (int) ($extras[$client->id] ?? 0));
        }

        return $out;
    }

    private function compute(Collection $slots, bool $hasCreatives, int $extras): array
    {
        $today = PlanScheduler::today();

        $statusOf = fn (Slot $s) => $s->creative?->status;
        $count = fn (CreativeStatus $st) => $slots->filter(fn (Slot $s) => $statusOf($s) === $st)->count();

        $planned = $slots->count();
        $published = $count(CreativeStatus::Published);
        $approved = $count(CreativeStatus::Approved);
        $awaiting = $count(CreativeStatus::AwaitingApproval);
        $late = $slots->filter(fn (Slot $s) => $s->date->lt($today) && $statusOf($s) !== CreativeStatus::Published)->count();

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
            'extras' => $extras,
        ];
    }
}
