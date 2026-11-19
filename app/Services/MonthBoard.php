<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Content;
use App\Models\Creative;
use App\Models\Slot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A month as a calendar grid (weeks start on Saturday), for the brand pages, the Content
 * Creator's and the Designer's calendars. Each day can hold its plan slot (with the content /
 * creative on it) and extras: contents on an extra day, and legacy creatives without content.
 */
class MonthBoard
{
    public function __construct(private PlanScheduler $scheduler) {}

    /**
     * @return array{weeks: list<list<array>>, days: list<array>}
     */
    public function forClient(Client $client, CarbonImmutable $month): array
    {
        $this->scheduler->ensureMonth($client, $month);

        $with = ['creative', 'design', 'writer:id,name', 'designer:id,name'];
        $slots = Slot::where('client_id', $client->id)->where('month', $month->toDateString())
            ->with(['content' => fn ($q) => $q->with($with), 'creative'])
            ->orderBy('date')->get()->keyBy(fn ($s) => $s->date->toDateString());
        $contents = Content::where('client_id', $client->id)->whereNull('slot_id')->forMonth($month)
            ->with($with)->orderBy('id')->get()->groupBy(fn ($c) => $c->date->toDateString());
        $legacy = Creative::where('client_id', $client->id)->whereNull('slot_id')->whereNull('content_id')->forMonth($month)
            ->orderBy('id')->get()->groupBy(fn ($c) => $c->date->toDateString());

        return $this->grid($month, fn (string $key) => [
            'slot' => $slots->get($key),
            'contents' => $contents->get($key, collect()),
            'legacy' => $legacy->get($key, collect()),
        ]);
    }

    /** A Designer's month: the contents the Lead gave them, across their brands. */
    public function forDesigner(User $designer, CarbonImmutable $month, ?int $clientId = null): array
    {
        $contents = Content::where('designer_id', $designer->id)
            ->where('status', \App\Enums\ContentStatus::Approved->value)
            ->whereHas('client', fn ($q) => $q->active())
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->forMonth($month)
            ->with(['client:id,name', 'design', 'creative'])
            ->orderBy('date')->orderBy('id')->get()
            ->groupBy(fn ($c) => $c->date->toDateString());

        return $this->grid($month, fn (string $key) => [
            'slot' => null,
            'contents' => $contents->get($key, collect()),
            'legacy' => collect(),
        ]);
    }

    /** @param  callable(string): array  $fill */
    private function grid(CarbonImmutable $month, callable $fill): array
    {
        $last = $month->endOfMonth()->startOfDay();
        $from = $month->subDays(($month->dayOfWeek - CarbonImmutable::SATURDAY + 7) % 7);
        $to = $last->addDays(6 - ($last->dayOfWeek - CarbonImmutable::SATURDAY + 7) % 7);

        $weeks = [];
        $days = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $inMonth = $day->month === $month->month;
            $cell = ['date' => $day, 'inMonth' => $inMonth] + ($inMonth ? $fill($key) : ['slot' => null, 'contents' => collect(), 'legacy' => collect()]);
            $weeks[intdiv((int) round($from->diffInDays($day)), 7)][] = $cell;
            if ($inMonth && ($cell['slot'] || $cell['contents']->isNotEmpty() || $cell['legacy']->isNotEmpty())) {
                $days[] = $cell;
            }
        }

        return ['weeks' => $weeks, 'days' => $days];
    }

    /** Months a calendar may open: from the earlier of the current month and $first, to two months ahead. */
    public static function monthOptions(?CarbonImmutable $first = null, int $ahead = 2): array
    {
        $current = PlanScheduler::currentMonth();
        $start = ($first ?? $current)->min($current);
        $end = $current->addMonths($ahead)->max($first ?? $current);
        $months = [];
        for ($m = $start; $m->lte($end); $m = $m->addMonth()) {
            $months[] = $m;
        }

        return $months;
    }

    public static function parseMonth(string $value, array $options): CarbonImmutable
    {
        try {
            $month = CarbonImmutable::createFromFormat('!Y-m', $value, config('app.timezone'));
        } catch (\Throwable) {
            $month = null;
        }
        $month ??= PlanScheduler::currentMonth();

        return $month->max($options[0])->min(end($options));
    }

    public static function parseDay(?string $value): ?CarbonImmutable
    {
        try {
            return $value ? CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.timezone')) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return Collection<int, Content> */
    public static function itemsOf(array $cell): Collection
    {
        return collect([$cell['slot']?->content])->filter()->concat($cell['contents']);
    }
}
