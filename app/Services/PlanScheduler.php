<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientPlan;
use App\Models\Slot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Monthly plans and their planned publishing days.
 *
 * Rules (agreed with the product owner):
 * - Calendar months. A plan's first month may start mid-month; all N creatives are then
 *   spread over the remaining days. Every later month starts on day 1.
 * - Slots are spread evenly, whole days, at most one plan post per day.
 * - Plan changes never touch the current month; they apply from the next month.
 * - Slots are generated lazily when a month is looked at, and never twice.
 */
class PlanScheduler
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone'))->startOfDay();
    }

    public static function currentMonth(): CarbonImmutable
    {
        return self::today()->startOfMonth();
    }

    public static function availableDays(CarbonImmutable $month, int $startDay = 1): int
    {
        return $month->daysInMonth - $startDay + 1;
    }

    /**
     * Evenly spread $count days across the month from $startDay.
     * Example: 10 posts from day 1 of a 30-day month → 1, 4, 7, … 28.
     *
     * @return list<CarbonImmutable>
     */
    public static function distribute(int $count, CarbonImmutable $month, int $startDay = 1): array
    {
        $month = $month->startOfMonth();
        $available = self::availableDays($month, $startDay);

        if ($count < 1 || $count > $available) {
            throw new InvalidArgumentException("Cannot place {$count} posts in {$available} days.");
        }

        $days = [];
        for ($i = 0; $i < $count; $i++) {
            $days[] = $month->addDays($startDay - 1 + intdiv($i * $available, $count));
        }

        return $days;
    }

    /** Creates the plan when a client is added. */
    public function createInitialPlan(Client $client, int $count, CarbonImmutable $startDate, ?User $by): ClientPlan
    {
        $plan = $client->plans()->create([
            'monthly_count' => $count,
            'effective_month' => $startDate->startOfMonth()->toDateString(),
            'start_day' => $startDate->day,
            'created_by' => $by?->id,
        ]);
        $client->unsetRelation('plans');

        return $plan;
    }

    public function hasStarted(Client $client): bool
    {
        $first = $client->firstMonth();

        return $first !== null && $first->lte(self::currentMonth());
    }

    /** The month a plan change would apply from. */
    public function changeAppliesFrom(Client $client): CarbonImmutable
    {
        return $this->hasStarted($client) ? self::currentMonth()->addMonth() : $client->firstMonth();
    }

    /**
     * Change the monthly count (and, before the client has started, the start date).
     * Never alters the current month.
     */
    public function changePlan(Client $client, int $count, ?CarbonImmutable $startDate, ?User $by): ClientPlan
    {
        return DB::transaction(function () use ($client, $count, $startDate, $by) {
            if (! $this->hasStarted($client)) {
                // Not started yet: edit the first plan in place (count and start date).
                $plan = $client->plans->first();
                $oldMonth = $plan->effective_month;
                $start = $startDate ?? $plan->effective_month->addDays($plan->start_day - 1);
                $plan->update([
                    'monthly_count' => $count,
                    'effective_month' => $start->startOfMonth()->toDateString(),
                    'start_day' => $start->day,
                ]);
                $from = $oldMonth->min($plan->effective_month);
            } else {
                $from = self::currentMonth()->addMonth();
                $plan = ClientPlan::updateOrCreate(
                    ['client_id' => $client->id, 'effective_month' => $from->toDateString()],
                    ['monthly_count' => $count, 'start_day' => 1, 'created_by' => $by?->id],
                );
            }

            // Future months get regenerated with the new plan next time they are opened.
            $client->slots()->where('month', '>=', $from->toDateString())->unused()->delete();
            $client->unsetRelation('plans');

            return $plan;
        });
    }

    /**
     * Make sure the month's planned days exist. Safe to call on every page view.
     *
     * After a plan change, slots that already hold a creative are kept; the month is then
     * topped up to the new count, skipping the kept days.
     */
    /** @param  list<string>|null  $existing  dates (Y-m-d) of the month's slots, if already looked up */
    public function ensureMonth(Client $client, CarbonImmutable $month, ?array $existing = null): void
    {
        $month = $month->startOfMonth();

        if ($client->isArchived()) {
            return;
        }

        $plan = $client->planFor($month);
        if (! $plan) {
            return;
        }

        $startDay = $plan->effective_month->equalTo($month) && $plan->is($client->plans->first()) ? $plan->start_day : 1;
        $count = min($plan->monthly_count, self::availableDays($month, $startDay));

        $existing ??= Slot::where('client_id', $client->id)->where('month', $month->toDateString())->pluck('date')
            ->map(fn (CarbonImmutable $d) => $d->toDateString())->all();

        if (count($existing) >= $count) {
            return;
        }

        $days = self::topUp(self::distribute($count, $month, $startDay), $existing);

        $now = now();
        $rows = array_map(fn (CarbonImmutable $day) => [
            'client_id' => $client->id,
            'client_plan_id' => $plan->id,
            'month' => $month->toDateString(),
            'date' => $day->toDateString(),
            'created_at' => $now,
            'updated_at' => $now,
        ], $days);

        // insertOrIgnore + the unique (client_id, date) key make concurrent first views harmless.
        Slot::insertOrIgnore($rows);
    }

    /**
     * Drop from the ideal spread one day per slot that already exists: the same day if it is
     * in the spread, otherwise the closest one left.
     *
     * @param  list<CarbonImmutable>  $ideal
     * @param  list<string>  $existing  Y-m-d
     * @return list<CarbonImmutable>
     */
    public static function topUp(array $ideal, array $existing): array
    {
        $left = collect($ideal)->keyBy(fn (CarbonImmutable $d) => $d->toDateString());

        $unmatched = [];
        foreach ($existing as $date) {
            $left->has($date) ? $left->forget($date) : $unmatched[] = $date;
        }

        foreach ($unmatched as $date) {
            if ($left->isEmpty()) {
                break;
            }
            $target = CarbonImmutable::parse($date);
            $closest = $left->sortBy(fn (CarbonImmutable $d) => abs($d->diffInDays($target)))->keys()->first();
            $left->forget($closest);
        }

        return $left->values()->all();
    }

    /** Planned count and plan details for a month, for display. */
    public function summaryFor(Client $client, CarbonImmutable $month): ?array
    {
        $plan = $client->planFor($month);
        if (! $plan) {
            return null;
        }

        $isFirst = $plan->is($client->plans->first()) && $plan->effective_month->equalTo($month->startOfMonth());

        return [
            'count' => $plan->monthly_count,
            'start_day' => $isFirst ? $plan->start_day : 1,
        ];
    }
}
