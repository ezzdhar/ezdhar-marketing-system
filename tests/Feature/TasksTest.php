<?php

namespace Tests\Feature;

use App\Enums\CreativeStatus;
use App\Livewire\Tasks\Employee;
use App\Livewire\Tasks\Index as Tasks;
use App\Models\Client;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ContentWorkflow;
use App\Services\CreativeWorkflow;
use App\Services\DesignWorkflow;
use App\Services\EmployeeWorkload;
use App\Services\PlanScheduler;
use App\Services\TaskQueue;
use App\Services\TaskWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Concerns\MakesDays;
use Tests\TestCase;

/** Each employee's queue in the Lead's order, the lock on everything but the first, and standalone tasks. */
class TasksTest extends TestCase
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
        $this->mod = User::factory()->moderator()->create(['name' => 'سارة']);
        $this->client = Client::factory()->create(['name' => 'أورجانيكو']);
        $this->client->platforms()->sync(Platform::limit(1)->pluck('id'));
        $this->client->members()->attach($this->mod->id, ['role' => 'moderator']);
        app(PlanScheduler::class)->createInitialPlan($this->client, 10, CarbonImmutable::parse('2026-11-01'), null);
        app(PlanScheduler::class)->ensureMonth($this->client->fresh(), CarbonImmutable::parse('2026-11-01'));
        $this->dayTeam($this->client);
    }

    private function slot(string $date): Slot
    {
        return $this->client->slots()->where('date', $date)->firstOrFail();
    }

    private function queue(): TaskQueue
    {
        return app(TaskQueue::class);
    }

    /** Approved content given to the Designer (design work), soonest first by default. */
    private function designWork(string $date, string $title)
    {
        return app(ContentWorkflow::class)->approve($this->writeContent($this->client, $this->slot($date), data: ['title' => $title]), $this->lead, $this->dayDesigner->id);
    }

    public function test_designer_works_only_on_the_first_and_the_lead_reorders(): void
    {
        $later = $this->designWork('2026-11-25', 'بعدين');
        $sooner = $this->designWork('2026-11-22', 'الأول');

        $this->assertSame(['design:'.$sooner->id, 'design:'.$later->id], $this->queue()->items($this->dayDesigner)->pluck('key')->all());

        // Not their turn → refused.
        try {
            app(DesignWorkflow::class)->create($this->client, $this->dayDesigner, ['link' => 'https://x.com/a'], $later);
            $this->fail('Only the first item may be worked on.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('queue', $e->errors());
        }

        // The Lead puts "later" first from the employee's page.
        Livewire::actingAs($this->lead)->test(Employee::class, ['user' => $this->dayDesigner])
            ->assertSee('بعدين')
            ->call('move', 'design:'.$later->id, 'top');
        $this->assertSame(['design:'.$later->id, 'design:'.$sooner->id], $this->queue()->items($this->dayDesigner)->pluck('key')->all());
        $this->assertTrue(UserNotification::where('user_id', $this->dayDesigner->id)->where('type', 'queue_changed')->exists());

        app(DesignWorkflow::class)->create($this->client, $this->dayDesigner, ['link' => 'https://x.com/a'], $later);
        $this->assertSame(['design:'.$sooner->id], $this->queue()->items($this->dayDesigner)->pluck('key')->all());

        // The Designer's page shows the lock on the one that isn't next.
        Livewire::actingAs($this->dayDesigner)->test(\App\Livewire\Designs\Index::class)
            ->call('openContent', $sooner->id)
            ->assertSet('showContent', true)
            ->assertDontSee('مش عليه الدور');
    }

    public function test_what_comes_back_for_edits_goes_to_the_top_by_itself(): void
    {
        $first = $this->designWork('2026-11-22', 'أ');
        $second = $this->designWork('2026-11-25', 'ب');
        $design = app(DesignWorkflow::class)->create($this->client, $this->dayDesigner, ['link' => 'https://x.com/a'], $first);
        $this->assertSame('design:'.$second->id, $this->queue()->nextKey($this->dayDesigner));

        app(DesignWorkflow::class)->reject($design, $this->lead, 'كبّر اللوجو');
        $items = $this->queue()->items($this->dayDesigner);
        $this->assertSame('design:'.$first->id, $items->first()['key']);
        $this->assertTrue($items->first()['returned']);

        // The writer too: a text sent back jumps ahead of a request.
        $request = app(ContentWorkflow::class)->request($this->client, $this->lead, ['title' => 'طلب', 'brief' => 'x', 'type' => 'graphic', 'writer_id' => $this->dayWriter->id], null, CarbonImmutable::parse('2026-11-20'));
        $sent = $this->writeContent($this->client, $this->slot('2026-11-28'));
        app(ContentWorkflow::class)->reject($sent, $this->lead, 'اختصر');
        $this->assertSame(['write:'.$sent->id, 'write:'.$request->id], $this->queue()->items($this->dayWriter)->pluck('key')->all());

        $this->expectException(ValidationException::class);
        app(ContentWorkflow::class)->update($request, $this->dayWriter, ['title' => 'طلب', 'body' => 'x', 'type' => 'graphic']);
    }

    public function test_moderator_publishes_in_order(): void
    {
        $today = $this->approvedCreative($this->client, $this->slot('2026-11-19'), data: ['title' => 'بكرة']);
        $later = $this->approvedCreative($this->client, $this->slot('2026-11-22'), data: ['title' => 'بعدين']);
        $links = [$this->client->platforms()->first()->id => 'https://instagram.com/p/1'];

        Livewire::actingAs($this->mod)->test(\App\Livewire\Publishing\Index::class)
            ->call('open', $later->id)
            ->assertSee('لسه مش عليه الدور');

        try {
            app(CreativeWorkflow::class)->publish($later, $this->mod, null, $links);
            $this->fail('Publishing out of order must be refused.');
        } catch (ValidationException) {
            $this->assertSame(CreativeStatus::Approved, $later->fresh()->status);
        }

        app(CreativeWorkflow::class)->publish($today, $this->mod, null, $links);
        app(CreativeWorkflow::class)->publish($later->fresh(), $this->mod, null, $links);
        $this->assertSame(CreativeStatus::Published, $later->fresh()->status);
    }

    public function test_lead_sends_a_standalone_task_employee_delivers_lead_returns_then_closes(): void
    {
        Livewire::actingAs($this->lead)->test(Tasks::class)
            ->call('newTask')
            ->call('saveTask')
            ->assertHasErrors(['user_id', 'title', 'description'])
            ->set('taskUserId', $this->dayDesigner->id)
            ->set('taskTitle', 'براندينج عميل جديد')
            ->set('taskDescription', 'لوجو وألوان وخطوط')
            ->set('taskClientId', $this->client->id)
            ->call('saveTask')
            ->assertHasNoErrors();

        $task = Task::firstOrFail();
        $this->assertSame(Task::OPEN, $task->status);
        $this->assertTrue(UserNotification::where('user_id', $this->dayDesigner->id)->where('type', 'task_assigned')->exists());

        // A content given to the Designer comes before it (by date; the task has none).
        $content = $this->designWork('2026-11-22', 'بوست');
        Livewire::actingAs($this->dayDesigner)->test(Tasks::class)
            ->assertSeeInOrder(['بوست', 'براندينج عميل جديد'])
            ->call('openMine', $task->id)
            ->assertSee('لسه مش عليه الدور');

        $this->queue()->move($this->dayDesigner, 'task:'.$task->id, 'top', $this->lead);
        Livewire::actingAs($this->dayDesigner)->test(Tasks::class)
            ->call('openMine', $task->id)
            ->call('submit')->assertHasErrors('note')
            ->set('link', 'https://drive.google.com/brand')
            ->call('submit')->assertHasNoErrors();
        $this->assertSame(Task::SUBMITTED, $task->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('type', 'task_submitted')->exists());

        Livewire::actingAs($this->lead)->test(Tasks::class)
            ->assertSee('اتسلّمت ومستنية مراجعتك')
            ->call('openTask', $task->id)
            ->set('returningTask', true)
            ->call('returnTask')->assertHasErrors('taskReason')
            ->set('taskReason', 'غيّر الألوان')
            ->call('returnTask')->assertHasNoErrors();

        $task->refresh();
        $this->assertSame(Task::OPEN, $task->status);
        $this->assertSame('task:'.$task->id, $this->queue()->nextKey($this->dayDesigner)); // back on top
        app(TaskWorkflow::class)->submit($task, $this->dayDesigner, 'غيّرتها', null);
        app(TaskWorkflow::class)->close($task->fresh(), $this->lead);
        $this->assertSame(Task::DONE, $task->fresh()->status);
        $this->assertSame('design:'.$content->id, $this->queue()->nextKey($this->dayDesigner));
    }

    public function test_only_the_lead_manages_queues_and_tasks_move_on_handover(): void
    {
        $this->actingAs($this->dayDesigner)->get(route('users.tasks', $this->dayWriter))->assertForbidden();
        $this->actingAs($this->dayDesigner)->get(route('tasks.index'))->assertOk()->assertSee('تاسكاتي');
        $this->actingAs($this->lead)->get(route('tasks.index'))->assertOk()->assertSee($this->dayDesigner->name);
        $this->actingAs($this->lead)->get(route('users.tasks', $this->dayDesigner))->assertOk();

        $task = app(TaskWorkflow::class)->create($this->lead, ['user_id' => $this->dayWriter->id, 'title' => 'تقرير', 'description' => 'x']);
        $workload = app(EmployeeWorkload::class);
        $this->assertContains('تاسك منفصل واحد لسه ما خلصش', $workload->openItems($this->dayWriter));

        $other = User::factory()->contentCreator()->create();
        $workload->reassign($this->dayWriter, $other, $this->lead, \App\Enums\Role::ContentCreator);
        $this->assertSame($other->id, $task->fresh()->user_id);
    }
}
