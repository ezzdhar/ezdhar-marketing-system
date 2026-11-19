<?php

namespace Tests\Feature;

use App\Enums\CreativeStatus;
use App\Livewire\Activity\Index as ActivityIndex;
use App\Livewire\Approvals\Index as Approvals;
use App\Livewire\Creatives\CreativeForm;
use App\Livewire\Dashboard\Index as Dashboard;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\Client;
use App\Models\Creative;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\CreativeWorkflow;
use App\Services\LeadDashboard;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Concerns\MakesDays;
use Tests\TestCase;

class ApprovalsTest extends TestCase
{
    use MakesDays;
    use RefreshDatabase;

    private User $lead;

    private User $mod;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        // Plan of 10 from Nov 1 → days 1, 4, 7, 10, 13, 16, 19, 22, 25, 28. Today is the 18th.
        CarbonImmutable::setTestNow('2026-11-18 10:00:00');
        $this->seed();
        $this->lead = User::withRole('lead')->first();
        $this->lead->update(['must_change_password' => false]);
        $this->mod = User::factory()->moderator()->create();
        $this->client = $this->makeClient('أورجانيكو', [$this->mod]);
        $this->dayTeam($this->client);
    }

    private function makeClient(string $name, array $members = [], int $count = 10): Client
    {
        $client = Client::factory()->create(['name' => $name]);
        $client->platforms()->sync(Platform::limit(2)->pluck('id'));
        foreach ($members as $m) {
            $client->members()->attach($m->id, ['role' => $m->role->value]);
        }
        app(PlanScheduler::class)->createInitialPlan($client, $count, CarbonImmutable::parse('2026-11-01'), null);
        app(PlanScheduler::class)->ensureMonth($client->fresh(), CarbonImmutable::parse('2026-11-01'));

        return $client->fresh();
    }

    private function workflow(): CreativeWorkflow
    {
        return app(CreativeWorkflow::class);
    }

    private function awaiting(string $date = '2026-11-22', ?Client $client = null, string $title = 'عرض الجمعة'): Creative
    {
        $client ??= $this->client;
        $slot = Slot::where('client_id', $client->id)->where('date', $date)->firstOrFail();

        return $this->finalLook($client, $slot, data: ['title' => $title, 'body' => 'كابشن']);
    }

    public function test_only_the_lead_opens_creatives_and_decides(): void
    {
        $c = $this->awaiting();

        $this->actingAs($this->mod)->get(route('approvals.index'))->assertForbidden();
        $this->actingAs($this->dayWriter)->get(route('approvals.index'))->assertForbidden();
        $this->actingAs($this->lead)->get(route('approvals.index'))->assertOk()->assertSee('عرض الجمعة');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->workflow()->approve($c, $this->mod);
    }

    public function test_lead_approves_from_inbox_and_moves_to_the_next_one(): void
    {
        $first = $this->awaiting('2026-11-19', title: 'الأول');
        $second = $this->awaiting('2026-11-22', title: 'التاني');

        $component = Livewire::actingAs($this->lead)->test(Approvals::class)
            ->assertSet('tab', 'awaiting')
            ->assertSeeInOrder(['الأول', 'التاني'])
            ->call('review', $first->id)
            ->assertSet('showReview', true)
            ->call('approveCreative')
            ->assertHasNoErrors()
            ->assertSet('reviewingId', $second->id)
            ->assertSet('showReview', true);

        $first->refresh();
        $this->assertSame(CreativeStatus::Approved, $first->status);
        $this->assertSame($this->lead->id, $first->approved_by);
        $this->assertSame('approved', $first->events()->first()->type);
        $this->assertTrue(UserNotification::where('user_id', $this->mod->id)->where('type', 'creative_approved')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->dayWriter->id)->where('type', 'creative_approved')->exists());

        // Last one: the modal closes.
        $component->call('approveCreative')->assertSet('showReview', false)->assertSet('reviewingId', null);
        $this->assertSame(CreativeStatus::Approved, $second->fresh()->status);
        $this->assertSame(['awaiting' => 0, 'needs_edits' => 0, 'approved' => 2], $component->get('counts'));
    }

    public function test_sending_back_needs_a_reason_and_who_it_goes_to(): void
    {
        $c = $this->awaiting();

        Livewire::actingAs($this->lead)->test(Approvals::class)
            ->call('review', $c->id)
            ->set('rejecting', true)
            ->set('reason', '   ')
            ->call('rejectCreative')
            ->assertHasErrors('reason');
        $this->assertSame(CreativeStatus::AwaitingApproval, $c->fresh()->status);

        Livewire::actingAs($this->lead)->test(Approvals::class)
            ->call('review', $c->id)
            ->set('reason', 'غيّر اللون للأخضر')
            ->set('returnTo', 'designer')
            ->call('rejectCreative')
            ->assertHasNoErrors()
            ->assertSet('showReview', false);

        $c->refresh();
        $this->assertSame(CreativeStatus::NeedsEdits, $c->status);
        $this->assertSame('غيّر اللون للأخضر', $c->rejection_reason);
        $this->assertSame('رجع لـالديزاينر: غيّر اللون للأخضر', $c->events()->first()->note);
        $note = UserNotification::where('user_id', $this->dayDesigner->id)->where('type', 'design_rejected')->firstOrFail();
        $this->assertStringContainsString('غيّر اللون للأخضر', $note->title);

        Livewire::actingAs($this->lead)->test(Approvals::class)
            ->call('setTab', 'needs_edits')
            ->assertSee('عند الديزاينر: غيّر اللون للأخضر');
    }

    public function test_decision_is_refused_if_another_lead_edited_during_the_review(): void
    {
        $c = $this->awaiting();
        $component = Livewire::actingAs($this->lead)->test(Approvals::class)->call('review', $c->id);

        $this->workflow()->update($c, User::factory()->lead()->create(), ['caption' => 'كابشن جديد']);

        $component->call('approveCreative')->assertHasErrors('status');
        $this->assertSame(CreativeStatus::AwaitingApproval, $c->fresh()->status);

        // Re-opening shows the new version and allows the decision.
        $component->call('review', $c->id)->assertSee('كابشن جديد')->call('approveCreative')->assertHasNoErrors();
        $this->assertSame(CreativeStatus::Approved, $c->fresh()->status);
    }

    public function test_cannot_decide_twice(): void
    {
        $c = $this->awaiting();
        $this->workflow()->approve($c, $this->lead);

        $this->expectException(ValidationException::class);
        $this->workflow()->approve($c->fresh(), $this->lead);
    }

    public function test_lead_can_approve_from_the_client_page_modal(): void
    {
        $c = $this->awaiting();

        Livewire::actingAs($this->lead)->test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $c->id)
            ->assertSee('قرارك')
            ->call('approveCreative')
            ->assertHasNoErrors()
            ->assertDispatched('creative-saved');
        $this->assertSame(CreativeStatus::Approved, $c->fresh()->status);

        // The Moderator sees no decision buttons.
        Livewire::actingAs($this->mod)->test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $c->id)
            ->assertDontSee('قرارك')
            ->call('approveCreative')
            ->assertForbidden();
    }

    public function test_final_look_link_opens_the_review_and_other_leads_are_told(): void
    {
        $other = User::factory()->lead()->create();
        $c = $this->awaiting();
        $note = UserNotification::where('user_id', $other->id)->where('type', 'creative_submitted')->firstOrFail();
        $this->assertSame(route('approvals.index', ['creative' => $c->id]), $note->url);
        $this->assertFalse(UserNotification::where('user_id', $this->lead->id)->where('type', 'creative_submitted')->exists()); // the one who approved

        Livewire::actingAs($this->lead)->withQueryParams(['creative' => $c->id])->test(Approvals::class)
            ->assertSet('showReview', true)
            ->assertSet('reviewingId', $c->id)
            ->assertSee('البصة الأخيرة');
    }

    public function test_client_filter(): void
    {
        $other = $this->makeClient('بيوتي', [$this->mod]);
        $this->awaiting();
        $this->awaiting('2026-11-22', $other, 'بوست بيوتي');

        Livewire::actingAs($this->lead)->test(Approvals::class)
            ->assertSee('عرض الجمعة')->assertSee('بوست بيوتي')
            ->set('clientFilter', $other->id)
            ->assertDontSee('عرض الجمعة')->assertSee('بوست بيوتي');
    }

    public function test_dashboard_counts_and_tasks(): void
    {
        $this->awaiting('2026-11-22');
        $this->makeClient('من غير فريق'); // no Admin / Moderator

        $service = app(LeadDashboard::class);
        $clients = $service->clients();
        $deadlines = $service->deadlines($clients);

        // Per client: days 1–16 passed empty (6 late); the 19th is empty within 2 days (at risk).
        $mine = collect($deadlines)->where('client.id', $this->client->id);
        $this->assertSame(6, $mine->where('state', 'late')->count());
        $this->assertSame(['2026-11-19'], $mine->where('state', 'at_risk')->map(fn ($d) => $d['date']->toDateString())->values()->all());

        $titles = array_column($service->tasks($clients, $deadlines), 'title');
        $this->assertSame('كرييتف واحد مستني بصتك الأخيرة', $titles[0]);
        $this->assertContains('أورجانيكو: 6 أيام متأخرة', $titles);
        $this->assertContains('أورجانيكو: يوم قرّب ولسه', $titles);
        $this->assertTrue(collect($titles)->contains(fn ($t) => str_starts_with($t, 'من غير فريق: ناقصه كونتنت كرييتور، ديزاينر، مودريتور')));

        $this->actingAs($this->lead)->get(route('dashboard'))->assertOk()->assertSee('المهام')->assertSee('أورجانيكو');
        $this->actingAs($this->mod)->get(route('dashboard'))->assertForbidden();
        Livewire::actingAs($this->mod)->test(Dashboard::class)->assertForbidden();
    }

    public function test_approved_or_published_days_are_not_at_risk_and_month_end_task_shows(): void
    {
        $c = $this->awaiting('2026-11-19');
        $this->workflow()->approve($c, $this->lead);

        $service = app(LeadDashboard::class);
        $clients = $service->clients();
        $this->assertEmpty(collect($service->deadlines($clients))->where('state', 'at_risk'));

        CarbonImmutable::setTestNow('2026-11-27 10:00:00');
        $clients = $service->clients();
        $deadlines = $service->deadlines($clients);
        // The window (27th–29th) holds the 28th; next month's slots are generated for the lookahead.
        $this->assertSame(['2026-11-28'], collect($deadlines)->where('state', 'at_risk')->map(fn ($d) => $d['date']->toDateString())->values()->all());
        $this->assertContains('راجع خطط شهر ديسمبر', array_column($service->tasks($clients, $deadlines), 'title'));
    }

    public function test_activity_log_lists_and_filters_events(): void
    {
        $c = $this->awaiting();
        $this->workflow()->reject($c, $this->lead, 'الصورة مش واضحة', 'designer');

        $this->actingAs($this->mod)->get(route('activity.index'))->assertForbidden();

        Livewire::actingAs($this->lead)->test(ActivityIndex::class)
            ->assertSee('الصورة مش واضحة')
            ->assertSee('اتعمل الكرييتف')
            ->set('type', 'rejected')
            ->assertSee('الصورة مش واضحة')
            ->assertDontSee('اتعمل الكرييتف')
            ->set('type', '')
            ->set('userFilter', $this->mod->id)
            ->assertDontSee('الصورة مش واضحة');
    }

    public function test_notifications_page_shows_only_mine_and_marks_read(): void
    {
        $this->awaiting();
        UserNotification::create(['user_id' => $this->mod->id, 'type' => 'x', 'title' => 'إشعار للأدمن']);

        $this->actingAs($this->lead)->get(route('notifications.index'))->assertOk()->assertSee('للموافقة')->assertDontSee('إشعار للأدمن');

        Livewire::actingAs($this->lead)->test(NotificationsIndex::class)
            ->set('unread', true)
            ->assertSee('للموافقة')
            ->call('markAllRead')
            ->assertDispatched('notifications-read')
            ->assertSee('مفيش إشعارات جديدة');
        $this->assertSame(0, UserNotification::where('user_id', $this->lead->id)->whereNull('read_at')->count());

        $note = UserNotification::where('user_id', $this->lead->id)->first();
        Livewire::actingAs($this->lead)->test(NotificationsIndex::class)->call('open', $note->id)->assertRedirect($note->url);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::actingAs($this->mod)->test(NotificationsIndex::class)->call('open', $note->id);
    }
}
