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

    /** Make sure the month's planned days exist. Safe to call on every page view. */
    public function ensureMonth(Client $client, CarbonImmutable $month): void
    {
        $month = $month->startOfMonth();

        if ($client->isArchived()) {
            return;
        }

        $plan = $client->planFor($month);
        if (! $plan) {
            return;
        }

        if (Slot::where('client_id', $client->id)->where('month', $month->toDateString())->exists()) {
            return;
        }

        $startDay = $plan->effective_month->equalTo($month) && $plan->is($client->plans->first()) ? $plan->start_day : 1;
        $count = min($plan->monthly_count, self::availableDays($month, $startDay));

        $now = now();
        $rows = array_map(fn (CarbonImmutable $day) => [
            'client_id' => $client->id,
            'client_plan_id' => $plan->id,
            'month' => $month->toDateString(),
            'date' => $day->toDateString(),
            'created_at' => $now,
            'updated_at' => $now,
        ], self::distribute($count, $month, $startDay));

        // insertOrIgnore + the unique (client_id, date) key make concurrent first views harmless.
        Slot::insertOrIgnore($rows);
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
