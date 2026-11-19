<?php

namespace Tests\Feature;

use App\Enums\CreativeStatus;
use App\Livewire\Clients\Show;
use App\Livewire\Creatives\CreativeForm;
use App\Livewire\Users\Index as UsersIndex;
use App\Models\Client;
use App\Models\Creative;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ClientProgress;
use App\Services\CreativeWorkflow;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CreativesTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $admin;

    private User $mod;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-18 10:00:00');
        $this->seed();
        $this->lead = User::withRole('lead')->first();
        $this->lead->update(['must_change_password' => false]);
        $this->admin = User::factory()->admin()->create();
        $this->mod = User::factory()->moderator()->create();
        $this->client = $this->makeClient([$this->admin, $this->mod]);
    }

    private function makeClient(array $members = [], int $count = 10): Client
    {
        $client = Client::factory()->create(['default_tov' => 'ودود وبسيط']);
        $client->platforms()->sync(Platform::limit(2)->pluck('id'));
        $client->members()->sync(collect($members)->pluck('id'));
        app(PlanScheduler::class)->createInitialPlan($client, $count, CarbonImmutable::parse('2026-11-01'), null);
        app(PlanScheduler::class)->ensureMonth($client->fresh(), CarbonImmutable::parse('2026-11-01'));

        return $client->fresh();
    }

    private function slot(string $date = '2026-11-22'): Slot
    {
        return $this->client->slots()->where('date', $date)->firstOrFail();
    }

    private function workflow(): CreativeWorkflow
    {
        return app(CreativeWorkflow::class);
    }

    private function awaiting(?Slot $slot = null): Creative
    {
        $c = $this->workflow()->create($this->client, $this->admin, ['title' => 'عرض الجمعة', 'design_link' => 'https://figma.com/x'], $slot ?? $this->slot());

        return $this->workflow()->submit($c, $this->admin);
    }

    public function test_admin_creates_draft_on_plan_day_with_client_tov_then_submits(): void
    {
        $this->actingAs($this->admin);
        $slot = $this->slot();

        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', slotId: $slot->id)
            ->assertSet('tov', 'ودود وبسيط')
            ->assertSet('date', '2026-11-22')
            ->set('title', 'عرض الويك إند')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('creative-saved');

        $creative = Creative::firstOrFail();
        $this->assertSame(CreativeStatus::Draft, $creative->status);
        $this->assertSame($slot->id, $creative->slot_id);
        $this->assertSame($this->admin->id, $creative->admin_id);

        // The design link is required before submitting.
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->call('submit')
            ->assertHasErrors('design_link');
        $this->assertSame(CreativeStatus::Draft, $creative->fresh()->status);

        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->set('design_link', 'https://www.figma.com/design/abc')
            ->call('submit')
            ->assertHasNoErrors();

        $creative->refresh();
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertNotNull($creative->submitted_at);
        $this->assertSame(['submitted', 'updated', 'created'], $creative->events()->pluck('type')->all());
        $this->assertSame(1, UserNotification::where('user_id', $this->lead->id)->where('type', 'creative_submitted')->count());
    }

    public function test_service_also_refuses_submit_without_design_link(): void
    {
        $c = $this->workflow()->create($this->client, $this->admin, ['title' => 'x'], $this->slot());
        $this->expectException(ValidationException::class);
        $this->workflow()->submit($c, $this->admin);
    }

    public function test_one_creative_per_plan_day(): void
    {
        $this->workflow()->create($this->client, $this->admin, ['title' => 'a'], $this->slot());
        $this->expectException(ValidationException::class);
        $this->workflow()->create($this->client, $this->admin, ['title' => 'b'], $this->slot());
    }

    public function test_only_the_clients_admins_can_create_or_edit(): void
    {
        $outsider = User::factory()->admin()->create();
        $slot = $this->slot();

        $this->actingAs($outsider);
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])->assertForbidden();

        foreach ([$this->mod, $this->lead] as $user) {
            $this->actingAs($user);
            Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
                ->call('open', slotId: $slot->id)
                ->assertForbidden();
        }

        $creative = $this->awaiting();
        $this->actingAs($this->mod);
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->assertSet('show', true)
            ->assertSee('فتح الديزاين')
            ->set('title', 'hack')
            ->call('save')
            ->assertForbidden();
        $this->assertSame('عرض الجمعة', $creative->fresh()->title);
    }

    public function test_extra_creative_sits_beside_a_plan_post_and_does_not_count(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', date: '2026-11-22')
            ->assertSet('slotId', null)
            ->set('title', 'إعلان عاجل')->set('design_link', 'https://figma.com/e')
            ->call('submit')
            ->assertHasNoErrors();

        $extra = Creative::firstOrFail();
        $this->assertTrue($extra->isExtra());
        $this->assertSame('2026-11-22', $extra->date->toDateString());

        $this->awaiting($this->slot('2026-11-22'));

        $p = app(ClientProgress::class)->forMonth($this->client);
        $this->assertSame(10, $p['planned']);
        $this->assertSame(1, $p['awaiting']);
        $this->assertSame(1, $p['extras']);
    }

    public function test_rejection_needs_a_reason_and_admin_fixes_and_resubmits(): void
    {
        $creative = $this->awaiting();

        try {
            $this->workflow()->reject($creative, $this->lead, '  ');
            $this->fail('Rejecting without a reason must fail.');
        } catch (ValidationException) {
        }

        $this->workflow()->reject($creative, $this->lead, 'غيّر اللون');
        $creative->refresh();
        $this->assertSame(CreativeStatus::NeedsEdits, $creative->status);
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->id)->where('type', 'creative_rejected')->count());

        $this->actingAs($this->admin);
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->assertSee('غيّر اللون')
            ->assertSee('إرسال للموافقة تاني')
            ->set('design_link', 'https://figma.com/v2')
            ->call('submit')
            ->assertHasNoErrors();

        $creative->refresh();
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertSame('resubmitted', $creative->events()->first()->type);
        $this->assertSame('غيّر اللون', $creative->events()->where('type', 'rejected')->first()->note);
    }

    public function test_editing_an_approved_creative_sends_it_back_and_tells_moderators(): void
    {
        $creative = $this->workflow()->approve($this->awaiting(), $this->lead);
        $this->assertSame(1, UserNotification::where('user_id', $this->mod->id)->where('type', 'creative_approved')->count());

        $this->actingAs($this->admin);
        $form = Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])->call('open', id: $creative->id)
            ->assertSee('حفظ وإرجاع للموافقة');

        // Saving without changes keeps it approved.
        $form->call('save');
        $this->assertSame(CreativeStatus::Approved, $creative->fresh()->status);

        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])->call('open', id: $creative->id)
            ->set('caption', 'كابشن جديد')->call('save')->assertHasNoErrors();

        $creative->refresh();
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertNull($creative->approved_by);
        $this->assertSame('edited_after_approval', $creative->events()->first()->type);
        $this->assertSame(1, UserNotification::where('user_id', $this->mod->id)->where('type', 'creative_unapproved')->count());
        $this->assertSame(2, UserNotification::where('user_id', $this->lead->id)->where('type', 'creative_submitted')->count());
    }

    public function test_only_drafts_are_deleted_and_published_is_read_only(): void
    {
        $draft = $this->workflow()->create($this->client, $this->admin, ['title' => 'x'], $this->slot('2026-11-25'));
        $sent = $this->awaiting();

        $this->actingAs($this->admin);
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])->call('open', id: $sent->id)->call('delete')->assertForbidden();
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])->call('open', id: $draft->id)->call('delete')->assertHasNoErrors();
        $this->assertNull(Creative::find($draft->id));
        $this->assertNotNull(Creative::find($sent->id));

        $sent->update(['status' => CreativeStatus::Published]);
        $this->assertFalse($this->workflow()->canEdit($this->admin, $sent->fresh()));
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $sent->id)->assertDontSee('حفظ التعديلات')
            ->set('title', 'x')->call('save')->assertForbidden();
    }

    public function test_progress_counts_statuses_and_flags_late_days(): void
    {
        // Slots for 10/month: 1, 4, 7, 10, 13, 16, 19, 22, 25, 28. Today is the 18th.
        $p = app(ClientProgress::class)->forMonth($this->client);
        $this->assertSame('new', $p['status']);

        $published = $this->workflow()->approve($this->awaiting($this->slot('2026-11-01')), $this->lead);
        $published->update(['status' => CreativeStatus::Published]);
        $this->workflow()->approve($this->awaiting($this->slot('2026-11-19')), $this->lead);
        $this->awaiting($this->slot('2026-11-22'));
        $this->workflow()->create($this->client, $this->admin, ['title' => 'd'], $this->slot('2026-11-25'));

        $p = app(ClientProgress::class)->forMonth($this->client);
        $this->assertSame([1, 1, 1, 7, 10], [$p['published'], $p['approved'], $p['awaiting'], $p['empty'], $p['percent']]);
        $this->assertSame(5, $p['late']); // 4, 7, 10, 13, 16
        $this->assertSame('late', $p['status']);

        $this->assertTrue(Creative::where('date', '2026-11-25')->first()->isLate() === false);
        $this->assertTrue(Creative::where('date', '2026-11-19')->first()->isAtRisk() === false); // approved
    }

    public function test_plan_change_keeps_days_that_have_creatives_and_tops_up(): void
    {
        $dec = CarbonImmutable::parse('2026-12-01');
        $scheduler = app(PlanScheduler::class);
        $scheduler->ensureMonth($this->client, $dec);
        $kept = $this->client->slots()->where('month', '2026-12-01')->orderBy('date')->get()[1]; // Dec 4
        $this->workflow()->create($this->client, $this->admin, ['title' => 'ahead'], $kept);

        $scheduler->changePlan($this->client->fresh(), 5, null, $this->lead);
        $client = $this->client->fresh();
        $scheduler->ensureMonth($client, $dec);

        $dates = $client->slots()->where('month', '2026-12-01')->pluck('date')->map->toDateString()->all();
        $this->assertCount(5, $dates);
        $this->assertContains('2026-12-04', $dates);
        $this->assertNotNull($kept->fresh()->creative);
        $this->assertSame(count($dates), count(array_unique($dates)));
    }

    public function test_top_up_drops_the_closest_ideal_days(): void
    {
        $ideal = PlanScheduler::distribute(5, CarbonImmutable::parse('2026-12-01')); // 1, 7, 13, 19, 25
        $days = PlanScheduler::topUp($ideal, ['2026-12-13', '2026-12-04']);
        $this->assertSame(['2026-12-07', '2026-12-19', '2026-12-25'], array_map(fn ($d) => $d->toDateString(), $days));
    }

    public function test_client_page_shows_creatives_list_and_opens_from_notification_link(): void
    {
        $creative = $this->awaiting();
        $this->actingAs($this->admin);

        Livewire::test(Show::class, ['client' => $this->client])
            ->assertSee('عرض الجمعة')
            ->assertSee('كرييتف إضافي')
            ->call('setView', 'list')
            ->call('setListStatus', 'awaiting_approval')
            ->assertSee('عرض الجمعة')
            ->call('setListStatus', 'empty')
            ->assertDontSee('عرض الجمعة');

        $this->get($this->workflow()->url($creative))->assertOk()->assertSee('عرض الجمعة');

        Livewire::withQueryParams(['creative' => $creative->id])
            ->test(Show::class, ['client' => $this->client])
            ->assertDispatched('open-creative', id: $creative->id);

        $this->actingAs($this->mod);
        Livewire::test(Show::class, ['client' => $this->client])->assertSee('عرض الجمعة')->assertDontSee('كرييتف إضافي')->assertDontSee('slotId:', false);
    }

    public function test_plan_slots_without_creatives_are_unused(): void
    {
        $this->workflow()->create($this->client, $this->admin, ['title' => 'x'], $this->slot());
        $this->assertSame(9, $this->client->slots()->unused()->count());
    }

    public function test_admin_with_unfinished_creatives_must_hand_them_over_before_deactivation(): void
    {
        $other = User::factory()->admin()->create();
        $this->client->members()->attach($other->id); // so the "only admin" rule is not what blocks
        $creative = $this->awaiting();
        $done = $this->workflow()->approve($this->awaiting($this->slot('2026-11-25')), $this->lead);

        $this->actingAs($this->lead);
        $page = Livewire::test(UsersIndex::class)
            ->call('confirmDeactivate', $this->admin->id)
            ->assertSet('openWork', ['كرييتف واحد لسه ما خلصش'])
            ->call('deactivate');
        $this->assertTrue($this->admin->fresh()->active);

        $page->call('reassign', 'admin')->assertHasErrors('reassignTo.admin')
            ->set('reassignTo.admin', $this->mod->id)->call('reassign', 'admin')->assertHasErrors('reassignTo.admin')
            ->set('reassignTo.admin', $other->id)->call('reassign', 'admin')->assertHasNoErrors()
            ->assertSet('openWork', [])
            ->call('deactivate');

        $this->assertFalse($this->admin->fresh()->active);
        $this->assertSame($other->id, $creative->fresh()->admin_id);
        $this->assertSame($this->admin->id, $done->fresh()->admin_id); // approved work stays put
        $this->assertSame('reassigned', $creative->events()->first()->type);
        $this->assertSame(1, UserNotification::where('user_id', $other->id)->where('type', 'work_reassigned')->count());
    }

    public function test_reassign_adds_the_new_person_to_sole_clients(): void
    {
        $newMod = User::factory()->moderator()->create();
        $this->actingAs($this->lead);

        Livewire::test(UsersIndex::class)
            ->call('confirmDeactivate', $this->mod->id)
            ->assertSet('openWork', ['المودريتور الوحيد على العميل '.$this->client->name])
            ->assertSet('reassignRoles.moderator.candidates', [$newMod->id => $newMod->name])
            ->set('reassignTo.moderator', $newMod->id)->call('reassign', 'moderator')
            ->assertSet('openWork', []);

        $this->assertTrue($this->client->members()->whereKey($newMod->id)->exists());
    }
}
