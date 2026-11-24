<?php

namespace Tests\Feature;

use App\Livewire\Clients\ClientForm;
use App\Livewire\Clients\Index;
use App\Livewire\Clients\Show;
use App\Livewire\Users\Index as UsersIndex;
use App\Models\Client;
use App\Models\Platform;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Concerns\MakesDays;
use Tests\TestCase;

class ClientsTest extends TestCase
{
    use MakesDays;
    use RefreshDatabase;

    private User $lead;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-18 10:00:00');
        $this->seed();
        $this->lead = User::withRole('lead')->first();
        $this->lead->update(['must_change_password' => false]);
    }

    private function makeClient(array $members = [], int $count = 10, string $start = '2026-11-01'): Client
    {
        $client = Client::factory()->create();
        $client->platforms()->sync(Platform::limit(2)->pluck('id'));
        $client->members()->sync(collect($members)->pluck('id'));
        app(PlanScheduler::class)->createInitialPlan($client, $count, CarbonImmutable::parse($start), null);

        return $client->fresh();
    }

    public function test_lead_creates_client_with_plan_team_and_platforms(): void
    {
        $writer = User::factory()->contentCreator()->create();
        $mod = User::factory()->moderator()->create();
        $this->actingAs($this->lead);

        Livewire::test(ClientForm::class)
            ->call('open')
            ->assertSet('start_date', '2026-12-01')
            ->set('name', 'مطعم الشرق')->set('field', 'مطاعم')
            ->set('brief_link', 'https://drive.google.com/x')
            ->set('monthly_count', 12)
            ->set('platformIds', Platform::limit(3)->pluck('id')->all())
            ->set('contentCreatorIds', [$writer->id])->set('moderatorIds', [$mod->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('client-saved');

        $client = Client::where('name', 'مطعم الشرق')->first();
        $this->assertCount(3, $client->platforms);
        $this->assertCount(2, $client->members);
        $this->assertSame(12, $client->plans->first()->monthly_count);
        $this->assertSame('2026-12-01', $client->firstMonth()->toDateString());
    }

    public function test_client_form_rejects_more_posts_than_remaining_days_and_bad_links(): void
    {
        $this->actingAs($this->lead);

        Livewire::test(ClientForm::class)
            ->call('open')
            ->set('name', 'X')->set('monthly_count', 20)->set('start_date', '2026-11-20')
            ->set('platformIds', [Platform::first()->id])
            ->call('save')
            ->assertHasErrors('monthly_count');

        Livewire::test(ClientForm::class)
            ->call('open')
            ->set('name', 'X')->set('monthly_count', 5)->set('brief_link', 'not a link')
            ->call('save')
            ->assertHasErrors(['brief_link', 'platformIds']);

        Livewire::test(ClientForm::class)
            ->call('open')
            ->set('name', 'X')->set('monthly_count', 5)->set('start_date', '2026-10-01')
            ->set('platformIds', [Platform::first()->id])
            ->call('save')
            ->assertHasErrors('start_date');
    }

    public function test_only_lead_can_use_client_form(): void
    {
        $this->actingAs(User::factory()->moderator()->create());
        Livewire::test(ClientForm::class)->assertForbidden();
    }

    public function test_team_members_see_only_their_active_clients(): void
    {
        $admin = User::factory()->moderator()->create();
        $mine = $this->makeClient([$admin]);
        $other = $this->makeClient();
        $archived = $this->makeClient([$admin]);
        $archived->update(['archived_at' => now()]);

        $this->actingAs($admin);
        Livewire::test(Index::class)->assertSee($mine->name)->assertDontSee($other->name)->assertDontSee($archived->name);

        $this->get(route('clients.show', $mine))->assertOk();
        $this->get(route('clients.show', $other))->assertForbidden();
        $this->get(route('clients.show', $archived))->assertForbidden();

        $this->actingAs($this->lead);
        Livewire::test(Index::class)->assertSee($mine->name)->assertSee($other->name);
    }

    public function test_client_page_shows_this_months_plan_days(): void
    {
        $client = $this->makeClient(count: 10);
        $this->actingAs($this->lead);

        Livewire::test(Show::class, ['client' => $client])
            ->assertSee('خطة الشهر')
            ->assertSee('10</b> بوست في الخطة', false);
        $this->assertSame(10, $client->slots()->count());
    }

    public function test_only_lead_edits_links_and_plan(): void
    {
        $admin = User::factory()->moderator()->create();
        $client = $this->makeClient([$admin]);

        $this->actingAs($admin);
        Livewire::test(Show::class, ['client' => $client])->call('editLink', 'brief_link')->assertForbidden();
        Livewire::test(Show::class, ['client' => $client])->call('openPlan')->assertForbidden();

        $this->actingAs($this->lead);
        Livewire::test(Show::class, ['client' => $client])
            ->call('editLink', 'strategy_link')->set('linkValue', 'https://docs.google.com/s')->call('saveLink')
            ->assertHasNoErrors();
        $this->assertSame('https://docs.google.com/s', $client->fresh()->strategy_link);
    }

    public function test_plan_change_from_client_page_keeps_current_month(): void
    {
        $client = $this->makeClient(count: 10);
        $this->actingAs($this->lead);

        Livewire::test(Show::class, ['client' => $client])
            ->call('openPlan')->assertSet('planCount', 10)
            ->set('planCount', 6)->call('savePlan')->assertHasNoErrors();

        $client = $client->fresh();
        $this->assertSame(10, $client->planFor(CarbonImmutable::parse('2026-11-01'))->monthly_count);
        $this->assertSame(6, $client->planFor(CarbonImmutable::parse('2026-12-01'))->monthly_count);
    }

    public function test_moderator_marks_pages_ready_and_lead_is_notified_once_all_ready(): void
    {
        $mod = User::factory()->moderator()->create();
        $client = $this->makeClient([$mod]);
        [$a, $b] = $client->platforms->pluck('id')->all();

        $this->actingAs($mod);
        $page = Livewire::test(Show::class, ['client' => $client]);

        $page->set("pageUrls.$a", '')->call('savePage', $a, true)->assertHasErrors("pageUrls.$a");

        $page->set("pageUrls.$a", 'https://instagram.com/x')->call('savePage', $a, true)->assertHasNoErrors();
        $this->assertSame(0, UserNotification::where('type', 'pages_ready')->count());

        $page->set("pageUrls.$b", 'https://facebook.com/x')->call('savePage', $b, true);
        $this->assertSame(1, UserNotification::where('user_id', $this->lead->id)->where('type', 'pages_ready')->count());
    }

    public function test_archive_hides_client_from_team(): void
    {
        $admin = User::factory()->moderator()->create();
        $client = $this->makeClient([$admin]);

        $this->actingAs($this->lead);
        Livewire::test(Show::class, ['client' => $client])->call('toggleArchive');
        $this->assertTrue($client->fresh()->isArchived());

        $this->actingAs($admin);
        $this->get(route('clients.show', $client))->assertForbidden();
    }

    public function test_lead_deletes_an_archived_client_after_typing_its_name(): void
    {
        $admin = User::factory()->moderator()->create();
        $client = $this->makeClient([$admin]);
        app(PlanScheduler::class)->ensureMonth($client, CarbonImmutable::parse('2026-11-01'));
        $slot = $client->slots()->first();
        $creative = $this->finalLook($client, $slot);
        UserNotification::create(['user_id' => $this->lead->id, 'type' => 'x', 'title' => 'x', 'url' => route('clients.show', ['client' => $client->id, 'creative' => $creative->id])]);

        $this->actingAs($this->lead);

        // Not archived → refused.
        Livewire::test(Show::class, ['client' => $client])->set('deleteConfirm', $client->name)->call('deleteClient')->assertForbidden();

        $client->update(['archived_at' => now()]);
        Livewire::test(Show::class, ['client' => $client])
            ->set('deleteConfirm', 'غلط')
            ->call('deleteClient')
            ->assertHasErrors('deleteConfirm')
            ->set('deleteConfirm', $client->name)
            ->call('deleteClient')
            ->assertRedirect(route('clients.index', ['archived' => 1]));

        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
        $this->assertDatabaseMissing('creatives', ['id' => $creative->id]);
        $this->assertSame(0, \App\Models\Slot::count());
        $this->assertSame(0, UserNotification::count());
        $this->assertTrue($admin->fresh()->exists);

        // Only the Lead.
        $other = $this->makeClient([$admin]);
        $other->update(['archived_at' => now()]);
        $this->actingAs($admin);
        $this->get(route('clients.show', $other))->assertForbidden();
    }

    public function test_progress_of_many_clients_uses_a_fixed_number_of_queries(): void
    {
        $clients = collect(range(1, 8))->map(fn () => $this->makeClient());
        $progress = app(\App\Services\ClientProgress::class);
        $loaded = Client::with('plans')->get();
        $progress->forClients($loaded); // first call creates the slots

        \Illuminate\Support\Facades\DB::enableQueryLog();
        $all = $progress->forClients(Client::with('plans')->get());
        $queries = count(\Illuminate\Support\Facades\DB::getQueryLog());

        $this->assertLessThanOrEqual(8, $queries);
        $this->assertSame(10, $all[$clients[0]->id]['planned']);
        $this->assertSame($progress->forMonth($clients[3]->fresh('plans')), $all[$clients[3]->id]);
    }

    public function test_month_end_reminder_reaches_lead_once(): void
    {
        $this->makeClient();
        CarbonImmutable::setTestNow('2026-11-26 09:00:00'); // 5 days left
        $this->actingAs($this->lead);

        $this->get('/clients')->assertOk()->assertSee('فاضل');
        $this->get('/clients');
        $this->assertSame(1, UserNotification::where('type', 'month_end')->count());

        CarbonImmutable::setTestNow('2026-11-20 09:00:00');
        UserNotification::query()->delete();
        $this->get('/clients');
        $this->assertSame(0, UserNotification::count());
    }

    public function test_sole_moderator_cannot_be_deactivated_until_replaced(): void
    {
        $admin = User::factory()->moderator()->create();
        $client = $this->makeClient([$admin]);
        $this->actingAs($this->lead);

        Livewire::test(UsersIndex::class)
            ->call('confirmDeactivate', $admin->id)
            ->assertSee($client->name)
            ->call('deactivate');
        $this->assertTrue($admin->fresh()->active);

        $client->members()->attach(User::factory()->moderator()->create());

        Livewire::test(UsersIndex::class)->call('confirmDeactivate', $admin->id)->call('deactivate');
        $this->assertFalse($admin->fresh()->active);
    }

    public function test_status_tabs_leave_the_archive(): void
    {
        $active = $this->makeClient();
        $archived = $this->makeClient();
        $archived->update(['archived_at' => now()]);
        $this->actingAs($this->lead);

        Livewire::test(Index::class)
            ->call('toggleArchived')
            ->assertSet('archived', true)
            ->assertSee($archived->name)->assertDontSee($active->name)
            ->call('setStatus', '')
            ->assertSet('archived', false)
            ->assertSee($active->name)->assertDontSee($archived->name)
            ->call('setStatus', 'late')
            ->call('toggleArchived')
            ->assertSet('status', '')
            ->assertSee($archived->name);
    }
}
