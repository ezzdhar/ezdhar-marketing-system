<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\DesignStatus;
use App\Livewire\Contents\Index as Contents;
use App\Livewire\Creatives\CreativeForm;
use App\Livewire\Designs\Index as Designs;
use App\Models\Client;
use App\Models\Content;
use App\Models\Design;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ContentWorkflow;
use App\Services\DesignWorkflow;
use App\Services\EmployeeWorkload;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContentsTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $admin;

    private User $writer;

    private User $video;

    private User $graphic;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-19 10:00:00');
        $this->seed();
        $this->lead = User::withRole('lead')->first();
        $this->lead->update(['must_change_password' => false]);
        $this->admin = User::factory()->admin()->create();
        $this->writer = User::factory()->create(['name' => 'ريم', 'roles' => ['content_creator']]);
        $this->video = User::factory()->designer('video')->create(['name' => 'كريم']);
        $this->graphic = User::factory()->designer('graphic')->create(['name' => 'هبة']);

        $this->client = Client::factory()->create(['name' => 'أورجانيكو']);
        $this->client->platforms()->sync(Platform::limit(2)->pluck('id'));
        $this->client->syncTeam([
            'admin' => [$this->admin->id],
            'content_creator' => [$this->writer->id],
            'designer' => [$this->video->id, $this->graphic->id],
        ]);
        app(PlanScheduler::class)->createInitialPlan($this->client, 10, CarbonImmutable::parse('2026-11-01'), null);
        app(PlanScheduler::class)->ensureMonth($this->client->fresh(), CarbonImmutable::parse('2026-11-01'));
    }

    private function contents(): ContentWorkflow
    {
        return app(ContentWorkflow::class);
    }

    private function approvedContent(string $type = 'video'): Content
    {
        $c = $this->contents()->create($this->client, $this->writer, ['title' => 'ريل العرض', 'body' => "خصم 20% 🌿\nاطلب دلوقتي", 'type' => $type]);

        return $this->contents()->approve($c, $this->lead);
    }

    public function test_content_creator_only_reaches_the_contents_page(): void
    {
        $this->actingAs($this->writer)->get('/')->assertRedirect(route('contents.index'));
        $this->actingAs($this->writer)->get(route('contents.index'))->assertOk();
        $this->actingAs($this->writer)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($this->writer)->get(route('designs.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('contents.index'))->assertForbidden();
        $this->actingAs($this->lead)->get(route('contents.index'))->assertOk();
    }

    public function test_writer_submits_lead_requests_edits_writer_fixes(): void
    {
        Livewire::actingAs($this->writer)->test(Contents::class)
            ->call('create')
            ->set('title', 'ريل العرض')->set('type', 'video')->set('body', '')
            ->call('save')->assertHasErrors('body')
            ->set('body', 'خصم 20%')
            ->call('save')->assertHasNoErrors()
            ->assertSet('tab', 'awaiting');

        $content = Content::first();
        $this->assertSame(ContentStatus::AwaitingApproval, $content->status);
        $this->assertSame('video', $content->type->value);
        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('type', 'content_submitted')->exists());

        Livewire::actingAs($this->lead)->test(Contents::class)
            ->call('open', $content->id)
            ->set('rejecting', true)->call('reject')->assertHasErrors('reason')
            ->set('reason', 'اكتب السعر')->call('reject')->assertHasNoErrors();
        $this->assertSame(ContentStatus::NeedsEdits, $content->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->writer->id)->where('type', 'content_rejected')->exists());

        Livewire::actingAs($this->writer)->test(Contents::class)
            ->assertSet('tab', 'needs_edits')
            ->call('open', $content->id)->assertSet('showForm', true)->assertSee('اكتب السعر')
            ->set('body', 'خصم 20% بـ 100 جنيه')->call('save')->assertHasNoErrors();
        $this->assertSame(ContentStatus::AwaitingApproval, $content->fresh()->status);
        $this->assertSame('resubmitted', $content->events()->first()->type);
    }

    public function test_approved_content_reaches_only_designers_of_its_type(): void
    {
        $content = $this->approvedContent('video');

        $this->assertTrue(UserNotification::where('user_id', $this->video->id)->where('type', 'content_ready')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->graphic->id)->where('type', 'content_ready')->exists());

        Livewire::actingAs($this->video)->test(Designs::class)->assertSet('tab', 'contents')->assertSee('ريل العرض');
        Livewire::actingAs($this->graphic)->test(Designs::class)->call('setTab', 'contents')->assertDontSee('ريل العرض');

        $this->expectException(HttpException::class);
        $this->contents()->claim($content, $this->graphic);
    }

    public function test_designer_takes_content_uploads_design_reviewed_together_then_admin_gets_both(): void
    {
        $content = $this->approvedContent('video');
        $other = User::factory()->designer('video')->create();
        $this->client->members()->attach($other->id, ['role' => 'designer']);

        // Take it: another video designer no longer sees it.
        Livewire::actingAs($this->video)->test(Designs::class)->call('claimContent', $content->id)->assertHasNoErrors();
        $this->assertSame($this->video->id, $content->fresh()->designer_id);
        Livewire::actingAs($other)->test(Designs::class)->call('setTab', 'contents')->assertDontSee('ريل العرض');

        // Upload the design for it.
        Livewire::actingAs($this->video)->test(Designs::class)
            ->call('designFor', $content->id)
            ->assertSet('contentId', $content->id)
            ->assertSee('خصم 20%')
            ->set('link', 'https://drive.google.com/reel')
            ->call('save')->assertHasNoErrors();

        $design = Design::first();
        $this->assertSame($content->id, $design->content_id);
        $this->assertSame('video', $design->type->value);
        $this->assertSame(DesignStatus::AwaitingApproval, $design->status);

        // Reviewed together; edits go to the designer.
        Livewire::actingAs($this->lead)->test(Designs::class)
            ->call('open', $design->id)->assertSee('خصم 20%')->assertSee('بتوافق على الكونتنت والديزاين مع بعض')
            ->set('reason', 'الفيديو أقصر')->call('reject')->assertHasNoErrors();
        $this->assertSame(DesignStatus::NeedsEdits, $design->fresh()->status);
        $this->assertSame(ContentStatus::Approved, $content->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->video->id)->where('type', 'design_rejected')->exists());

        $this->designs()->update($design->fresh(), $this->video, ['link' => 'https://drive.google.com/reel-15s']);
        $this->designs()->approve($design->fresh(), $this->lead);
        $this->assertTrue(UserNotification::where('user_id', $this->writer->id)->where('type', 'design_approved')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->admin->id)->where('type', 'design_approved')->exists());

        // The Admin picks it: link and caption come from the design and its content.
        $slot = Slot::where('client_id', $this->client->id)->where('date', '2026-11-22')->first();
        Livewire::actingAs($this->admin)->test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', null, $slot->id)
            ->set('design_id', $design->id)
            ->assertSet('design_link', 'https://drive.google.com/reel-15s')
            ->assertSet('caption', "خصم 20% 🌿\nاطلب دلوقتي")
            ->call('submit')->assertHasNoErrors();
        $this->assertSame($design->id, $slot->creative()->first()->design_id);

        // The writer sees it as ready.
        Livewire::actingAs($this->writer)->test(Contents::class)->call('setTab', 'done')->assertSee('ريل العرض');
    }

    public function test_one_design_per_content_and_only_the_taker_uploads(): void
    {
        $content = $this->approvedContent('video');
        $other = User::factory()->designer('video')->create();
        $this->client->members()->attach($other->id, ['role' => 'designer']);

        $this->designs()->create($this->client, $this->video, ['link' => 'https://x.com/a'], $content);

        try {
            $this->designs()->create($this->client, $other, ['link' => 'https://x.com/b'], $content->fresh());
            $this->fail('A second designer should be refused');
        } catch (ValidationException) {
            $this->assertSame(1, Design::count());
        }
    }

    public function test_open_content_and_taken_content_move_on_handover(): void
    {
        $open = $this->contents()->create($this->client, $this->writer, ['title' => 'لسه', 'body' => 'x', 'type' => 'graphic']);
        $taken = $this->approvedContent('video');
        $this->contents()->claim($taken, $this->video);

        $workload = app(EmployeeWorkload::class);
        $this->assertSame(['كونتنت واحد لسه ما اتوافقش عليه'], $workload->openItems($this->writer));
        $this->assertSame(['كونتنت واحد واخده ولسه ما رفعش الديزاين'], $workload->openItems($this->video));

        $writer2 = User::factory()->create(['roles' => ['content_creator']]);
        $video2 = User::factory()->designer('video')->create();
        $workload->reassign($this->writer, $writer2, $this->lead, \App\Enums\Role::ContentCreator);
        $workload->reassign($this->video, $video2, $this->lead, \App\Enums\Role::Designer);

        $this->assertSame($writer2->id, $open->fresh()->writer_id);
        $this->assertSame($video2->id, $taken->fresh()->designer_id);
        $this->assertTrue($this->client->hasMember($writer2, \App\Enums\Role::ContentCreator));
        $this->assertFalse($workload->hasOpenWork($this->writer));
    }

    private function designs(): DesignWorkflow
    {
        return app(DesignWorkflow::class);
    }
}
