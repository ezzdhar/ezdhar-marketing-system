<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\CreativeStatus;
use App\Enums\DesignStatus;
use App\Livewire\Clients\Show;
use App\Livewire\Creatives\CreativeForm;
use App\Livewire\Users\Index as UsersIndex;
use App\Models\Client;
use App\Models\Content;
use App\Models\Creative;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ClientProgress;
use App\Services\ContentWorkflow;
use App\Services\CreativeWorkflow;
use App\Services\DesignWorkflow;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Concerns\MakesDays;
use Tests\TestCase;

/** A day's creative: made from content + design, the Lead's final look, swapping days, requests. */
class CreativesTest extends TestCase
{
    use MakesDays;
    use RefreshDatabase;

    private User $lead;

    private User $mod;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-18 10:00:00');
        $this->seed();
        $this->lead = User::withRole('lead')->first();
        $this->lead->update(['must_change_password' => false]);
        $this->mod = User::factory()->moderator()->create();
        $this->client = $this->makeClient([$this->mod]);
        $this->dayTeam($this->client);
    }

    private function makeClient(array $members = [], int $count = 10): Client
    {
        $client = Client::factory()->create(['default_tov' => 'ودود وبسيط']);
        $client->platforms()->sync(Platform::limit(2)->pluck('id'));
        foreach ($members as $m) {
            $client->members()->attach($m->id, ['role' => $m->role->value]);
        }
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

    public function test_approving_content_and_design_makes_the_days_creative_for_the_final_look(): void
    {
        $creative = $this->finalLook($this->client, $this->slot(), data: ['tov' => 'هادي', 'references' => ['https://behance.net/r1']]);

        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertSame($this->slot()->id, $creative->slot_id);
        $this->assertSame('2026-11-22', $creative->date->toDateString());
        $this->assertSame('كابشن العرض', $creative->caption);
        $this->assertSame('هادي', $creative->tov); // the content's TOV, not the client's
        $this->assertSame('https://figma.com/x', $creative->design_link);
        $this->assertNotNull($creative->content_id);

        // The final look sends it to the Moderators, and tells the writer and the Designer.
        $this->actingAs($this->lead);
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->assertSee('البصة الأخيرة')
            ->assertSee('https://behance.net/r1')
            ->call('approveCreative')
            ->assertHasNoErrors();

        $this->assertSame(CreativeStatus::Approved, $creative->fresh()->status);
        $this->assertSame(1, UserNotification::where('user_id', $this->mod->id)->where('type', 'creative_approved')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->dayWriter->id)->where('type', 'creative_approved')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->dayDesigner->id)->where('type', 'creative_approved')->count());
    }

    public function test_final_look_sends_back_to_the_designer_and_their_fix_brings_it_back(): void
    {
        $creative = $this->finalLook($this->client, $this->slot());
        $this->actingAs($this->lead);

        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->set('rejecting', true)
            ->set('reason', 'كبّر اللوجو')
            ->call('rejectCreative')
            ->assertHasErrors('returnTo')
            ->set('returnTo', 'designer')
            ->call('rejectCreative')
            ->assertHasNoErrors();

        $creative->refresh();
        $design = $creative->design;
        $this->assertSame(CreativeStatus::NeedsEdits, $creative->status);
        $this->assertSame('designer', $creative->returned_to);
        $this->assertSame(DesignStatus::NeedsEdits, $design->status);
        $this->assertSame(ContentStatus::Approved, $creative->content->status);
        $this->assertSame(1, UserNotification::where('user_id', $this->dayDesigner->id)->where('type', 'design_rejected')->count());

        app(DesignWorkflow::class)->update($design, $this->dayDesigner, ['link' => 'https://figma.com/v2']);
        app(DesignWorkflow::class)->approve($design->fresh(), $this->lead);

        $creative->refresh();
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertSame('https://figma.com/v2', $creative->design_link);
        $this->assertNull($creative->returned_to);
        $this->assertSame(1, Creative::count());
    }

    public function test_final_look_sends_back_to_the_writer_and_their_fix_brings_it_back(): void
    {
        $creative = $this->finalLook($this->client, $this->slot());
        $this->workflow()->reject($creative, $this->lead, 'غيّر الكابشن', 'writer');

        $content = $creative->content->fresh();
        $this->assertSame(ContentStatus::NeedsEdits, $content->status);
        $this->assertSame('needs_edits', $content->stage());
        $this->assertSame(1, UserNotification::where('user_id', $this->dayWriter->id)->where('type', 'content_rejected')->count());

        $contents = app(ContentWorkflow::class);
        $contents->update($content, $this->dayWriter, ['body' => 'كابشن جديد']);
        $contents->approve($content->fresh(), $this->lead); // keeps the Designer; design already approved

        $creative->refresh();
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertSame('كابشن جديد', $creative->caption);
    }

    public function test_only_the_lead_edits_and_editing_an_approved_creative_sends_it_back(): void
    {
        $creative = $this->approvedCreative($this->client, $this->slot());

        $this->actingAs($this->mod);
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->assertSee('فتح الديزاين')
            ->assertDontSee('تعديل بسيط')
            ->call('startEditing')
            ->assertForbidden();

        $this->actingAs($this->lead);
        Livewire::test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', id: $creative->id)
            ->call('startEditing')
            ->assertSee('حفظ وإرجاع للبصة الأخيرة')
            ->set('caption', 'كابشن جديد')
            ->call('save')
            ->assertHasNoErrors();

        $creative->refresh();
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertSame('edited_after_approval', $creative->events()->first()->type);
        $this->assertSame(1, UserNotification::where('user_id', $this->mod->id)->where('type', 'creative_unapproved')->count());

        $creative->update(['status' => CreativeStatus::Published]);
        $this->assertFalse($this->workflow()->canEdit($this->lead, $creative->fresh()));
    }

    public function test_lead_swaps_two_days_and_moves_one_to_an_extra_day(): void
    {
        $a = $this->writeContent($this->client, $this->slot('2026-11-22'), data: ['title' => 'أ']);
        $b = $this->finalLook($this->client, $this->slot('2026-11-25'), data: ['title' => 'ب'])->content;
        $contents = app(ContentWorkflow::class);

        $contents->move($a, $this->lead, $this->slot('2026-11-25'));
        $a->refresh();
        $b->refresh();
        $this->assertSame('2026-11-25', $a->date->toDateString());
        $this->assertSame('2026-11-22', $b->date->toDateString());
        $this->assertSame($this->slot('2026-11-22')->id, $b->slot_id);
        $this->assertSame('2026-11-22', $b->creative->date->toDateString()); // the creative follows its content
        $this->assertSame($b->slot_id, $b->creative->slot_id);
        $this->assertSame('moved', $a->events()->first()->type);
        $this->assertGreaterThan(0, UserNotification::where('user_id', $this->dayDesigner->id)->where('type', 'content_moved')->count());

        // To an empty plan day, then an extra day.
        $contents->move($a, $this->lead, $this->slot('2026-11-28'));
        $this->assertSame('2026-11-28', $a->fresh()->date->toDateString());
        $contents->move($a->fresh(), $this->lead, null, CarbonImmutable::parse('2026-11-30'));
        $a->refresh();
        $this->assertTrue($a->isExtra());
        $this->assertSame('2026-11-30', $a->date->toDateString());

        // Only the Lead moves, and published days stay put.
        try {
            $contents->move($a, $this->dayWriter, $this->slot('2026-11-28'));
            $this->fail('Only the Lead moves days.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
        }
        $b->creative->update(['status' => CreativeStatus::Published]);
        $this->expectException(ValidationException::class);
        $contents->move($a->fresh(), $this->lead, $this->slot('2026-11-22'));
    }

    public function test_lead_moves_from_the_client_page(): void
    {
        $a = $this->writeContent($this->client, $this->slot('2026-11-22'));
        $this->actingAs($this->lead);

        Livewire::test(Show::class, ['client' => $this->client])
            ->call('openContent', $a->id)
            ->assertSet('showItem', true)
            ->set('moving', true)
            ->assertSee('فاضي')
            ->set('moveTarget', 'slot:'.$this->slot('2026-11-25')->id)
            ->call('moveItem')
            ->assertHasNoErrors();

        $this->assertSame('2026-11-25', $a->fresh()->date->toDateString());
    }

    public function test_lead_requests_a_content_that_becomes_the_writers_task(): void
    {
        $this->actingAs($this->lead);
        Livewire::test(Show::class, ['client' => $this->client])
            ->call('addOnDay', '2026-11-22')
            ->assertSet('showRequest', true)
            ->assertSet('requestWriterId', $this->dayWriter->id)
            ->call('saveRequest')
            ->assertHasErrors(['title', 'brief'])
            ->set('requestTitle', 'إعلان الجمعة البيضاء')
            ->set('requestBrief', 'خصم 30% على كل حاجة')
            ->set('requestDesignerId', $this->dayDesigner->id)
            ->call('saveRequest')
            ->assertHasNoErrors();

        $content = Content::firstOrFail();
        $this->assertSame(ContentStatus::Requested, $content->status);
        $this->assertTrue($content->isExtra());
        $this->assertSame($this->dayDesigner->id, $content->designer_id);
        $this->assertSame(1, UserNotification::where('user_id', $this->dayWriter->id)->where('type', 'content_requested')->count());

        // The writer writes it → it goes to the Lead, then the chosen Designer.
        $contents = app(ContentWorkflow::class);
        $this->assertTrue($contents->canEdit($this->dayWriter, $content));
        $contents->update($content, $this->dayWriter, ['body' => 'الكابشن', 'title' => 'إعلان الجمعة البيضاء', 'type' => 'graphic']);
        $this->assertSame(ContentStatus::AwaitingApproval, $content->fresh()->status);
        $contents->approve($content->fresh(), $this->lead);
        $this->assertSame($this->dayDesigner->id, $content->fresh()->designer_id);
    }

    public function test_extra_day_sits_beside_a_plan_post_and_does_not_count(): void
    {
        $this->approvedCreative($this->client, $this->slot('2026-11-22'));
        $extra = $this->approvedCreative($this->client, null, '2026-11-22', ['title' => 'إعلان عاجل']);
        $this->assertTrue($extra->isExtra());

        $p = app(ClientProgress::class)->forMonth($this->client);
        $this->assertSame(10, $p['planned']);
        $this->assertSame(1, $p['approved']);
        $this->assertSame(1, $p['extras']);
    }

    public function test_progress_counts_statuses_and_flags_late_days(): void
    {
        // Slots for 10/month: 1, 4, 7, 10, 13, 16, 19, 22, 25, 28. Today is the 18th.
        $p = app(ClientProgress::class)->forMonth($this->client);
        $this->assertSame('new', $p['status']);

        $published = $this->approvedCreative($this->client, $this->slot('2026-11-01'));
        $published->update(['status' => CreativeStatus::Published]);
        $this->approvedCreative($this->client, $this->slot('2026-11-19'));
        $this->finalLook($this->client, $this->slot('2026-11-22'));

        $p = app(ClientProgress::class)->forMonth($this->client);
        $this->assertSame([1, 1, 1, 7, 10], [$p['published'], $p['approved'], $p['awaiting'], $p['empty'], $p['percent']]);
        $this->assertSame(5, $p['late']); // 4, 7, 10, 13, 16
        $this->assertSame('late', $p['status']);
    }

    public function test_plan_change_keeps_days_that_have_content_and_tops_up(): void
    {
        $dec = CarbonImmutable::parse('2026-12-01');
        $scheduler = app(PlanScheduler::class);
        $scheduler->ensureMonth($this->client, $dec);
        $kept = $this->client->slots()->where('month', '2026-12-01')->orderBy('date')->get()[1]; // Dec 4
        $this->writeContent($this->client, $kept);

        $scheduler->changePlan($this->client->fresh(), 5, null, $this->lead);
        $client = $this->client->fresh();
        $scheduler->ensureMonth($client, $dec);

        $dates = $client->slots()->where('month', '2026-12-01')->pluck('date')->map->toDateString()->all();
        $this->assertCount(5, $dates);
        $this->assertContains('2026-12-04', $dates);
        $this->assertNotNull($kept->fresh()->content);
    }

    public function test_top_up_drops_the_closest_ideal_days(): void
    {
        $ideal = PlanScheduler::distribute(5, CarbonImmutable::parse('2026-12-01')); // 1, 7, 13, 19, 25
        $days = PlanScheduler::topUp($ideal, ['2026-12-13', '2026-12-04']);
        $this->assertSame(['2026-12-07', '2026-12-19', '2026-12-25'], array_map(fn ($d) => $d->toDateString(), $days));
    }

    public function test_client_page_shows_days_and_opens_from_notification_link(): void
    {
        $creative = $this->finalLook($this->client, $this->slot());
        $this->writeContent($this->client, $this->slot('2026-11-25'), data: ['title' => 'لسه في الكونتنت']);
        $this->actingAs($this->lead);

        Livewire::test(Show::class, ['client' => $this->client])
            ->assertSee('عرض الجمعة')
            ->assertSee('اطلب كونتنت إضافي')
            ->call('setView', 'list')
            ->call('setListStatus', 'final_look')
            ->assertSee('عرض الجمعة')
            ->assertDontSee('لسه في الكونتنت')
            ->call('setListStatus', 'writing')
            ->assertSee('لسه في الكونتنت')
            ->call('setListStatus', 'empty')
            ->assertDontSee('عرض الجمعة');

        $this->get($this->workflow()->url($creative))->assertOk()->assertSee('عرض الجمعة');

        Livewire::withQueryParams(['creative' => $creative->id])
            ->test(Show::class, ['client' => $this->client])
            ->assertDispatched('open-creative', id: $creative->id);

        // Moderators see the days but only open what is ready to publish.
        $this->actingAs($this->mod);
        Livewire::test(Show::class, ['client' => $this->client])
            ->assertSee('عرض الجمعة')
            ->assertDontSee('اطلب كونتنت')
            ->call('openContent', $creative->content_id)
            ->assertForbidden();
    }

    public function test_plan_slots_with_content_are_not_unused(): void
    {
        $this->writeContent($this->client, $this->slot());
        $this->assertSame(9, $this->client->slots()->unused()->count());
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
