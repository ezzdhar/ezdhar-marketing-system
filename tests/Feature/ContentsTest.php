<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\CreativeStatus;
use App\Enums\DesignStatus;
use App\Livewire\Contents\Index as Contents;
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

/** The Content Creator's calendar, the Lead's review and the Designer it goes to. */
class ContentsTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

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
        $this->writer = User::factory()->create(['name' => 'ريم', 'roles' => ['content_creator']]);
        $this->video = User::factory()->designer('video')->create(['name' => 'كريم']);
        $this->graphic = User::factory()->designer('graphic')->create(['name' => 'هبة']);

        $this->client = Client::factory()->create(['name' => 'أورجانيكو', 'default_tov' => 'TOV العميل']);
        $this->client->platforms()->sync(Platform::limit(2)->pluck('id'));
        $this->client->syncTeam([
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

    private function designs(): DesignWorkflow
    {
        return app(DesignWorkflow::class);
    }

    private function slot(string $date = '2026-11-22'): Slot
    {
        return Slot::where('client_id', $this->client->id)->where('date', $date)->firstOrFail();
    }

    private function approvedContent(string $type = 'video', ?User $designer = null): Content
    {
        $c = $this->contents()->create($this->client, $this->writer, ['title' => 'ريل العرض', 'body' => "خصم 20% 🌿\nاطلب دلوقتي", 'type' => $type], $this->slot());

        return $this->contents()->approve($c, $this->lead, ($designer ?? ($type === 'video' ? $this->video : $this->graphic))->id);
    }

    public function test_content_creator_only_reaches_the_contents_page(): void
    {
        $this->actingAs($this->writer)->get('/')->assertRedirect(route('contents.index'));
        $this->actingAs($this->writer)->get(route('contents.index'))->assertOk()->assertSee('أورجانيكو');
        $this->actingAs($this->writer)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($this->writer)->get(route('designs.index'))->assertForbidden();
        $this->actingAs($this->lead)->get(route('contents.index'))->assertOk();
    }

    public function test_writer_writes_a_plan_day_with_its_own_tov_and_references(): void
    {
        Livewire::actingAs($this->writer)->test(Contents::class)
            ->assertSet('clientFilter', $this->client->id)
            ->assertSee('اكتب بوست الخطة')
            ->call('emptySlot', $this->slot()->id)
            ->assertSet('showForm', true)
            ->assertSet('tov', '') // not the client's
            ->set('title', 'ريل العرض')->set('type', 'video')->set('body', '')
            ->call('save')->assertHasErrors('body')
            ->set('body', 'خصم 20%')
            ->set('tov', 'حماسي')
            ->set('references.0', 'not a link')
            ->call('save')->assertHasErrors('references.0')
            ->set('references.0', 'https://behance.net/a')
            ->call('addReference')
            ->set('references.1', 'https://pinterest.com/b')
            ->call('addReference')
            ->call('save')->assertHasNoErrors();

        $content = Content::first();
        $this->assertSame(ContentStatus::AwaitingApproval, $content->status);
        $this->assertSame($this->slot()->id, $content->slot_id);
        $this->assertSame('2026-11-22', $content->date->toDateString());
        $this->assertSame('حماسي', $content->tov);
        $this->assertSame(['https://behance.net/a', 'https://pinterest.com/b'], $content->referenceList()); // the empty one is dropped
        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('type', 'content_submitted')->exists());

        // One content per plan day.
        $this->expectException(ValidationException::class);
        $this->contents()->create($this->client, $this->writer, ['title' => 'b', 'body' => 'b', 'type' => 'graphic'], $this->slot());
    }

    public function test_writer_adds_an_extra_day_but_not_in_the_past(): void
    {
        $page = Livewire::actingAs($this->writer)->test(Contents::class)
            ->call('addOnDay', '2026-11-22')
            ->assertSet('date', '2026-11-22')
            ->set('title', 'بوست المناسبة')->set('body', 'كل سنة وانتم طيبين')
            ->call('save')->assertHasNoErrors();

        $extra = Content::first();
        $this->assertTrue($extra->isExtra());
        $this->assertSame('2026-11-22', $extra->date->toDateString());

        $page->call('writeExtra')->set('date', '2026-11-10')->set('title', 'x')->set('body', 'x')
            ->call('save')->assertHasErrors('date');
        $this->assertSame(1, Content::count());
    }

    public function test_lead_approves_picking_the_designer_or_asks_for_edits(): void
    {
        $content = $this->contents()->create($this->client, $this->writer, ['title' => 'ريل', 'body' => 'x', 'type' => 'video'], $this->slot());

        Livewire::actingAs($this->lead)->test(Contents::class)
            ->call('open', $content->id)
            ->assertSet('designerId', $this->video->id) // the only video Designer
            ->set('rejecting', true)->call('reject')->assertHasErrors('reason')
            ->set('reason', 'اكتب السعر')->call('reject')->assertHasNoErrors();
        $this->assertSame(ContentStatus::NeedsEdits, $content->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->writer->id)->where('type', 'content_rejected')->exists());

        Livewire::actingAs($this->writer)->test(Contents::class)
            ->assertSee('اكتب السعر')
            ->call('edit', $content->id)->assertSet('showForm', true)
            ->set('body', 'بـ 100 جنيه')->call('save')->assertHasNoErrors();
        $this->assertSame(ContentStatus::AwaitingApproval, $content->fresh()->status);

        // A Designer of another type is refused.
        try {
            $this->contents()->approve($content->fresh(), $this->lead, $this->graphic->id);
            $this->fail('A graphic Designer cannot take a video.');
        } catch (ValidationException) {
        }

        Livewire::actingAs($this->lead)->test(Contents::class)
            ->call('open', $content->id)->call('approve')->assertHasNoErrors();
        $this->assertSame($this->video->id, $content->fresh()->designer_id);
        $this->assertTrue(UserNotification::where('user_id', $this->video->id)->where('type', 'content_ready')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->graphic->id)->where('type', 'content_ready')->exists());
    }

    public function test_designer_sees_their_content_uploads_and_the_lead_reviews_both(): void
    {
        $content = $this->approvedContent('video');

        Livewire::actingAs($this->graphic)->test(Designs::class)->assertDontSee('ريل العرض');
        Livewire::actingAs($this->video)->test(Designs::class)
            ->assertSee('ريل العرض')
            ->call('openContent', $content->id)
            ->assertSee('خصم 20%')
            ->set('link', 'https://drive.google.com/reel')
            ->call('save')->assertHasNoErrors();

        $design = Design::first();
        $this->assertSame($content->id, $design->content_id);
        $this->assertSame(DesignStatus::AwaitingApproval, $design->status);

        // Only the Designer it was given to.
        try {
            $this->designs()->create($this->client, $this->graphic, ['link' => 'https://x.com/b'], $content->fresh());
            $this->fail('Another Designer must be refused');
        } catch (ValidationException|HttpException) {
            $this->assertSame(1, Design::count());
        }

        Livewire::actingAs($this->lead)->test(Designs::class)
            ->call('open', $design->id)->assertSee('خصم 20%')->assertSee('بتوافق على الكونتنت والديزاين مع بعض')
            ->set('reason', 'الفيديو أقصر')->call('reject')->assertHasNoErrors();
        $this->assertSame(DesignStatus::NeedsEdits, $design->fresh()->status);

        Livewire::actingAs($this->video)->test(Designs::class)
            ->assertSee('الفيديو أقصر')
            ->call('openContent', $content->id)
            ->set('link', 'https://drive.google.com/reel-15s')
            ->call('save')->assertHasNoErrors();

        Livewire::actingAs($this->lead)->test(Designs::class)->call('open', $design->id)->call('approve')->assertHasNoErrors();
        $creative = $content->fresh()->creative;
        $this->assertSame(CreativeStatus::AwaitingApproval, $creative->status);
        $this->assertSame('https://drive.google.com/reel-15s', $creative->design_link);
        $this->assertTrue(UserNotification::where('user_id', $this->writer->id)->where('type', 'design_approved')->exists());
        $this->assertSame('final_look', $content->fresh()->stage());
    }

    public function test_lead_changes_the_designer_until_the_design_is_uploaded(): void
    {
        $other = User::factory()->designer('video')->create();
        $this->client->members()->attach($other->id, ['role' => 'designer']);
        $content = $this->approvedContent('video');

        $this->contents()->assignDesigner($content, $this->lead, $other->id);
        $this->assertSame($other->id, $content->fresh()->designer_id);
        $this->assertTrue(UserNotification::where('user_id', $this->video->id)->where('type', 'content_unassigned')->exists());

        $this->designs()->create($this->client, $other, ['link' => 'https://x.com/a'], $content->fresh());
        $this->expectException(ValidationException::class);
        $this->contents()->assignDesigner($content->fresh(), $this->lead, $this->video->id);
    }

    public function test_open_content_and_design_work_move_on_handover(): void
    {
        $open = $this->contents()->create($this->client, $this->writer, ['title' => 'لسه', 'body' => 'x', 'type' => 'graphic'], $this->slot('2026-11-25'));
        $taken = $this->approvedContent('video');

        $workload = app(EmployeeWorkload::class);
        $this->assertSame(['كونتنت واحد لسه ما اتوافقش عليه (أو مطلوب يكتبه)'], $workload->openItems($this->writer));
        $this->assertSame(['كونتنت واحد عليه ولسه ما رفعش الديزاين'], $workload->openItems($this->video));

        $writer2 = User::factory()->create(['roles' => ['content_creator']]);
        $video2 = User::factory()->designer('video')->create();
        $workload->reassign($this->writer, $writer2, $this->lead, \App\Enums\Role::ContentCreator);
        $workload->reassign($this->video, $video2, $this->lead, \App\Enums\Role::Designer);

        $this->assertSame($writer2->id, $open->fresh()->writer_id);
        $this->assertSame($video2->id, $taken->fresh()->designer_id);
        $this->assertTrue($this->client->hasMember($writer2, \App\Enums\Role::ContentCreator));
        $this->assertFalse($workload->hasOpenWork($this->writer));
    }
}
