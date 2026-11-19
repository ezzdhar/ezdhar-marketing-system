<?php

namespace Tests\Feature;

use App\Enums\CreativeStatus;
use App\Enums\DesignStatus;
use App\Livewire\Clients\ClientForm;
use App\Livewire\Creatives\CreativeForm;
use App\Livewire\Designs\Index as Designs;
use App\Livewire\Users\Index as Users;
use App\Models\Client;
use App\Models\Design;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\CreativeWorkflow;
use App\Services\DesignWorkflow;
use App\Services\EmployeeWorkload;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DesignsTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $admin;

    private User $mod;

    private User $designer;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-19 10:00:00');
        $this->seed();
        $this->lead = User::where('role', 'lead')->first();
        $this->lead->update(['must_change_password' => false]);
        $this->admin = User::factory()->admin()->create(['name' => 'منى علي']);
        $this->mod = User::factory()->moderator()->create();
        $this->designer = User::factory()->designer('video')->create(['name' => 'كريم']);
        $this->client = $this->makeClient('أورجانيكو', [$this->admin, $this->mod, $this->designer]);
    }

    private function makeClient(string $name, array $members = []): Client
    {
        $client = Client::factory()->create(['name' => $name, 'brief_link' => 'https://drive.google.com/brief']);
        $client->platforms()->sync(Platform::limit(2)->pluck('id'));
        $client->members()->sync(collect($members)->pluck('id'));
        app(PlanScheduler::class)->createInitialPlan($client, 10, CarbonImmutable::parse('2026-11-01'), null);
        app(PlanScheduler::class)->ensureMonth($client->fresh(), CarbonImmutable::parse('2026-11-01'));

        return $client->fresh();
    }

    private function designs(): DesignWorkflow
    {
        return app(DesignWorkflow::class);
    }

    private function upload(string $title = 'ريل العرض', ?User $by = null): Design
    {
        return $this->designs()->create($this->client, $by ?? $this->designer, ['title' => $title, 'link' => 'https://drive.google.com/reel']);
    }

    private function approvedDesign(string $title = 'ريل العرض'): Design
    {
        return $this->designs()->approve($this->upload($title), $this->lead);
    }

    public function test_lead_creates_a_designer_with_a_specialty_and_assigns_them_to_a_brand(): void
    {
        Livewire::actingAs($this->lead)->test(Users::class)
            ->call('create')
            ->set('name', 'هبة')
            ->set('email', 'heba@example.com')
            ->set('role', 'designer')
            ->set('specialty', 'graphic')
            ->call('save')
            ->assertHasNoErrors();

        $heba = User::where('email', 'heba@example.com')->first();
        $this->assertTrue($heba->isDesigner());
        $this->assertSame('Designer · جرافيك', $heba->roleTitle());

        Livewire::actingAs($this->lead)->test(ClientForm::class)
            ->call('open', $this->client->id)
            ->assertSet('designerIds', [$this->designer->id])
            ->call('toggle', 'designerIds', $heba->id)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($this->client->fresh()->hasDesigner($heba));
        // Admins and Moderators are kept.
        $this->assertTrue($this->client->fresh()->hasAdmin($this->admin));
    }

    public function test_designers_only_reach_the_designs_page(): void
    {
        $this->actingAs($this->designer)->get('/')->assertRedirect(route('designs.index'));
        $this->actingAs($this->designer)->get(route('designs.index'))->assertOk()->assertSee('أورجانيكو')->assertSee('البريف');
        $this->actingAs($this->designer)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($this->designer)->get(route('clients.show', $this->client))->assertForbidden();
        $this->actingAs($this->designer)->get(route('approvals.index'))->assertForbidden();
        $this->actingAs($this->mod)->get(route('designs.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('designs.index'))->assertOk();
        $this->actingAs($this->lead)->get(route('designs.index'))->assertOk();
    }

    public function test_designer_uploads_for_a_brand_and_the_lead_is_notified(): void
    {
        Livewire::actingAs($this->designer)->test(Designs::class)
            ->call('create')
            ->assertSet('formClient', $this->client->id)
            ->set('title', 'ريل العرض')
            ->set('link', 'not a link')
            ->call('save')
            ->assertHasErrors('link')
            ->set('link', 'https://drive.google.com/reel')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('tab', 'awaiting')
            ->assertSee('ريل العرض');

        $design = Design::first();
        $this->assertSame(DesignStatus::AwaitingApproval, $design->status);
        $this->assertSame('video', $design->type->value);
        $this->assertSame($this->designer->id, $design->designer_id);
        $this->assertSame('submitted', $design->events()->first()->type);
        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('type', 'design_submitted')->exists());

        // Not on the brand → refused.
        $other = $this->makeClient('تاني', [$this->admin]);
        $this->expectException(HttpException::class);
        $this->designs()->create($other, $this->designer, ['title' => 'x', 'link' => 'https://x.com']);
    }

    public function test_lead_requests_edits_with_a_reason_and_the_designer_fixes_and_resubmits(): void
    {
        $design = $this->upload();

        Livewire::actingAs($this->lead)->test(Designs::class)
            ->assertSet('tab', 'awaiting')
            ->call('open', $design->id)
            ->set('rejecting', true)
            ->call('reject')
            ->assertHasErrors('reason')
            ->set('reason', 'الفيديو طويل، خليه 15 ثانية')
            ->call('reject')
            ->assertHasNoErrors()
            ->assertSet('showItem', false);

        $design->refresh();
        $this->assertSame(DesignStatus::NeedsEdits, $design->status);
        $this->assertTrue(UserNotification::where('user_id', $this->designer->id)->where('type', 'design_rejected')->exists());

        // The Designer lands on "needs edits"; opening it goes straight to the form with the reason.
        Livewire::actingAs($this->designer)->test(Designs::class)
            ->assertSet('tab', 'needs_edits')
            ->call('open', $design->id)
            ->assertSet('showForm', true)
            ->assertSee('الفيديو طويل')
            ->set('link', 'https://drive.google.com/reel-15s')
            ->call('save')
            ->assertHasNoErrors();

        $design->refresh();
        $this->assertSame(DesignStatus::AwaitingApproval, $design->status);
        $this->assertSame('resubmitted', $design->events()->first()->type);
    }

    public function test_approval_notifies_designer_and_brand_admins_and_locks_the_design(): void
    {
        $first = $this->upload('الأول');
        $second = $this->upload('التاني');

        Livewire::actingAs($this->lead)->test(Designs::class)
            ->call('open', $first->id)
            ->call('approve')
            ->assertHasNoErrors()
            ->assertSet('openId', $second->id);

        $first->refresh();
        $this->assertSame(DesignStatus::Approved, $first->status);
        $this->assertTrue(UserNotification::where('user_id', $this->designer->id)->where('type', 'design_approved')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->admin->id)->where('type', 'design_approved')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->mod->id)->where('type', 'design_approved')->exists());

        // Read-only after approval.
        $this->assertFalse($this->designs()->canEdit($this->designer, $first));

        // The Admin sees approved designs only.
        Livewire::actingAs($this->admin)->test(Designs::class)
            ->assertSet('tab', 'available')
            ->assertSee('الأول')
            ->assertDontSee('التاني');
    }

    public function test_admin_uses_an_approved_design_in_a_creative_and_it_goes_to_the_lead(): void
    {
        $design = $this->approvedDesign();
        $pending = $this->upload('بوستر معلّق');
        $slot = Slot::where('client_id', $this->client->id)->where('date', '2026-11-22')->first();

        Livewire::actingAs($this->admin)->test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', null, $slot->id)
            ->assertSee('ريل العرض')
            ->assertDontSee('بوستر معلّق')
            ->set('design_id', $design->id)
            ->assertSet('design_link', 'https://drive.google.com/reel')
            ->assertSet('title', 'ريل العرض')
            ->set('caption', 'عرض الجمعة')
            ->call('submit')
            ->assertHasNoErrors();

        $creative = $slot->creative()->first();
        $this->assertSame($design->id, $creative->design_id);
        $this->assertSame('https://drive.google.com/reel', $creative->design_link);
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertSame('used', $design->events()->first()->type);
        $this->assertTrue(UserNotification::where('user_id', $this->designer->id)->where('type', 'design_used')->exists());

        // Used → no longer available, and can't be used twice.
        $this->assertCount(0, app(CreativeWorkflow::class)->availableDesigns($this->client));
        $this->expectException(ValidationException::class);
        app(CreativeWorkflow::class)->create($this->client, $this->admin, ['title' => 'تاني', 'design_id' => $design->id], null, CarbonImmutable::parse('2026-11-23'));
    }

    public function test_admin_can_still_use_their_own_link_and_releasing_a_design_makes_it_available_again(): void
    {
        $design = $this->approvedDesign();
        $wf = app(CreativeWorkflow::class);

        // Own link, no designer.
        $own = $wf->create($this->client, $this->admin, ['title' => 'إعلان مستعجل', 'design_link' => 'https://figma.com/own'], null, CarbonImmutable::parse('2026-11-20'));
        $this->assertNull($own->design_id);

        // Use the design in a draft, then switch to an own link → released.
        $draft = $wf->create($this->client, $this->admin, ['title' => 'بوست', 'design_id' => $design->id], null, CarbonImmutable::parse('2026-11-21'));
        $wf->update($draft, $this->admin, ['design_id' => null, 'design_link' => 'https://figma.com/mine']);
        $this->assertNull($draft->fresh()->design_id);
        $this->assertSame('released', $design->events()->first()->type);
        $this->assertCount(1, $wf->availableDesigns($this->client));

        // Use it again, then delete the draft → released again.
        $draft2 = $wf->create($this->client, $this->admin, ['title' => 'بوست 2', 'design_id' => $design->id], null, CarbonImmutable::parse('2026-11-24'));
        $wf->delete($draft2, $this->admin);
        $this->assertCount(1, $wf->availableDesigns($this->client));
    }

    public function test_only_the_owner_edits_or_deletes_before_approval(): void
    {
        $design = $this->upload();
        $other = User::factory()->designer()->create();
        $this->client->members()->attach($other->id);

        $this->assertFalse($this->designs()->canEdit($other, $design));
        $this->assertFalse($this->designs()->canEdit($this->admin, $design));

        Livewire::actingAs($this->designer)->test(Designs::class)
            ->call('edit', $design->id)
            ->set('confirmDelete', true)
            ->call('delete')
            ->assertHasNoErrors();
        $this->assertDatabaseMissing('designs', ['id' => $design->id]);

        // Only the Lead decides.
        $again = $this->upload();
        $this->expectException(HttpException::class);
        $this->designs()->approve($again, $this->admin);
    }

    public function test_deactivating_a_designer_with_open_designs_needs_a_reassign(): void
    {
        $this->upload();
        $this->approvedDesign('اتوافق');
        $heba = User::factory()->designer()->create();

        $workload = app(EmployeeWorkload::class);
        $this->assertSame(['ديزاين واحد لسه ما اتوافقش عليه'], $workload->openItems($this->designer));

        $moved = $workload->reassign($this->designer, $heba, $this->lead);
        $this->assertSame(1, $moved['designs']);
        $this->assertSame(1, $moved['clients']);
        $this->assertFalse($workload->hasOpenWork($this->designer));
        $this->assertTrue($this->client->fresh()->hasDesigner($heba));
        $this->assertSame(1, Design::where('designer_id', $heba->id)->count());

        // Being the only designer on a brand is not open work by itself.
        $this->assertSame(['ديزاين واحد لسه ما اتوافقش عليه'], $workload->openItems($heba));
    }

    public function test_lead_dashboard_lists_designs_waiting(): void
    {
        $this->upload();
        $this->actingAs($this->lead)->get(route('dashboard'))->assertOk()->assertSee('ديزاين واحد مستني موافقتك');
    }
}
