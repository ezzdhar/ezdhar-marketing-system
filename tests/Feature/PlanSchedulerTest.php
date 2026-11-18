<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Slot;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private PlanScheduler $scheduler;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-18 10:00:00');
        $this->scheduler = app(PlanScheduler::class);
    }

    private function days(Client $client, string $month): array
    {
        $this->scheduler->ensureMonth($client->fresh(), CarbonImmutable::parse($month));

        return Slot::where('client_id', $client->id)->where('month', $month)->orderBy('date')->get()
            ->map(fn ($s) => $s->date->day)->all();
    }

    public function test_even_spread_over_full_month(): void
    {
        $days = array_map(fn ($d) => $d->day, PlanScheduler::distribute(10, CarbonImmutable::parse('2026-11-01')));
        $this->assertSame([1, 4, 7, 10, 13, 16, 19, 22, 25, 28], $days);

        $days = array_map(fn ($d) => $d->day, PlanScheduler::distribute(15, CarbonImmutable::parse('2026-11-01')));
        $this->assertSame(range(1, 29, 2), $days);

        $this->assertCount(31, PlanScheduler::distribute(31, CarbonImmutable::parse('2026-12-01')));
    }

    public function test_more_posts_than_days_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PlanScheduler::distribute(29, CarbonImmutable::parse('2026-02-01'));
    }

    public function test_mid_month_start_spreads_all_posts_over_remaining_days(): void
    {
        $client = Client::factory()->create();
        $this->scheduler->createInitialPlan($client, 8, CarbonImmutable::parse('2026-11-15'), null);

        $days = $this->days($client, '2026-11-01');
        $this->assertCount(8, $days);
        $this->assertSame(15, $days[0]);
        $this->assertLessThanOrEqual(30, end($days));
        $this->assertSame(count($days), count(array_unique($days)));

        // The next month repeats the plan from day 1.
        $this->assertSame(1, $this->days($client, '2026-12-01')[0]);
        $this->assertCount(8, $this->days($client, '2026-12-01'));
    }

    public function test_generation_is_idempotent_and_nothing_before_start(): void
    {
        $client = Client::factory()->create();
        $this->scheduler->createInitialPlan($client, 5, CarbonImmutable::parse('2026-12-01'), null);

        $this->assertSame([], $this->days($client, '2026-11-01'));
        $this->days($client, '2026-12-01');
        $this->days($client, '2026-12-01');
        $this->assertSame(5, Slot::where('client_id', $client->id)->count());
    }

    public function test_plan_change_after_start_applies_next_month_only(): void
    {
        $client = Client::factory()->create();
        $this->scheduler->createInitialPlan($client, 10, CarbonImmutable::parse('2026-11-01'), null);
        $this->days($client, '2026-11-01');
        $this->days($client, '2026-12-01'); // already looked at next month

        $this->scheduler->changePlan($client->fresh(), 5, null, null);

        $this->assertCount(10, $this->days($client, '2026-11-01'), 'current month untouched');
        $this->assertCount(5, $this->days($client, '2026-12-01'), 'next month regenerated');
        $this->assertCount(5, $this->days($client, '2027-01-01'));

        // Changing again in the same month updates the same next-month version.
        $this->scheduler->changePlan($client->fresh(), 7, null, null);
        $this->assertSame(2, $client->plans()->count());
        $this->assertCount(7, $this->days($client, '2026-12-01'));
    }

    public function test_plan_change_before_start_can_move_the_start_date(): void
    {
        $client = Client::factory()->create();
        $this->scheduler->createInitialPlan($client, 10, CarbonImmutable::parse('2026-12-01'), null);
        $this->days($client, '2026-12-01');

        $this->scheduler->changePlan($client->fresh(), 4, CarbonImmutable::parse('2027-01-10'), null);

        $this->assertSame([], $this->days($client, '2026-12-01'));
        $jan = $this->days($client, '2027-01-01');
        $this->assertCount(4, $jan);
        $this->assertSame(10, $jan[0]);
    }

    public function test_archived_clients_get_no_new_slots(): void
    {
        $client = Client::factory()->create(['archived_at' => now()]);
        $this->scheduler->createInitialPlan($client, 10, CarbonImmutable::parse('2026-11-01'), null);

        $this->assertSame([], $this->days($client, '2026-11-01'));
    }
}
