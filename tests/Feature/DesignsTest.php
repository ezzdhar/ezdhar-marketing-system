<?php

namespace Tests\Feature;

use App\Livewire\Clients\ClientForm;
use App\Livewire\Users\Index as Users;
use App\Models\Client;
use App\Models\Design;
use App\Models\Platform;
use App\Models\User;
use App\Services\ContentWorkflow;
use App\Services\DesignWorkflow;
use App\Services\EmployeeWorkload;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Concerns\MakesDays;
use Tests\TestCase;

class DesignsTest extends TestCase
{
    use MakesDays;
    use RefreshDatabase;

    private User $lead;

    private User $mod;

    private User $designer;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-19 10:00:00');
        $this->seed();
        $this->lead = User::withRole('lead')->first();
        $this->lead->update(['must_change_password' => false]);
        $this->mod = User::factory()->moderator()->create();
        $this->client = Client::factory()->create(['name' => 'أورجانيكو', 'brief_link' => 'https://drive.google.com/brief']);
        $this->client->platforms()->sync(Platform::limit(2)->pluck('id'));
        $this->client->members()->attach($this->mod->id, ['role' => 'moderator']);
        app(PlanScheduler::class)->createInitialPlan($this->client, 10, CarbonImmutable::parse('2026-11-01'), null);
        [, $this->designer] = $this->dayTeam($this->client);
    }

    private function upload(): Design
    {
        $content = app(ContentWorkflow::class)->approve($this->writeContent($this->client, null, '2026-11-22'), $this->lead, $this->designer->id);

        return app(DesignWorkflow::class)->create($this->client, $this->designer, ['link' => 'https://drive.google.com/reel'], $content);
    }

    public function test_lead_creates_a_designer_with_a_specialty_and_assigns_them_to_a_brand(): void
    {
        Livewire::actingAs($this->lead)->test(Users::class)
            ->call('create')
            ->set('name', 'هبة')
            ->set('email', 'heba@example.com')
            ->set('roles', ['designer'])
            ->set('specialty', 'graphic')
            ->call('save')
            ->assertHasNoErrors();

        $heba = User::where('email', 'heba@example.com')->first();
        $this->assertTrue($heba->isDesigner());
        $this->assertSame('Designer (جرافيك)', $heba->roleTitle());

        Livewire::actingAs($this->lead)->test(ClientForm::class)
            ->call('open', $this->client->id)
            ->assertSet('designerIds', [$this->designer->id])
            ->call('toggle', 'designerIds', $heba->id)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($this->client->fresh()->hasDesigner($heba));
        // The others are kept.
        $this->assertTrue($this->client->fresh()->hasMember($this->mod, \App\Enums\Role::Moderator));
        $this->assertTrue($this->client->fresh()->hasMember($this->dayWriter, \App\Enums\Role::ContentCreator));
    }

    public function test_designers_only_reach_the_designs_page(): void
    {
        $this->actingAs($this->designer)->get('/')->assertRedirect(route('designs.index'));
        $this->actingAs($this->designer)->get(route('designs.index'))->assertOk()->assertSee('أورجانيكو')->assertSee('البريف');
        $this->actingAs($this->designer)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($this->designer)->get(route('clients.show', $this->client))->assertForbidden();
        $this->actingAs($this->designer)->get(route('approvals.index'))->assertForbidden();
        $this->actingAs($this->mod)->get(route('designs.index'))->assertForbidden();
        $this->actingAs($this->lead)->get(route('designs.index'))->assertOk();
    }

    public function test_deactivating_a_designer_with_open_designs_needs_a_reassign(): void
    {
        $this->upload();
        $heba = User::factory()->designer()->create();

        $workload = app(EmployeeWorkload::class);
        $this->assertSame(['ديزاين واحد لسه ما اتوافقش عليه'], $workload->openItems($this->designer));

        $moved = $workload->reassign($this->designer, $heba, $this->lead);
        $this->assertSame(1, $moved['designs']);
        $this->assertSame(1, $moved['clients']);
        $this->assertFalse($workload->hasOpenWork($this->designer));
        $this->assertTrue($this->client->fresh()->hasDesigner($heba));
        $this->assertSame(1, Design::where('designer_id', $heba->id)->count());
    }

    public function test_lead_dashboard_lists_designs_waiting(): void
    {
        $this->upload();
        $this->actingAs($this->lead)->get(route('dashboard'))->assertOk()->assertSee('ديزاين واحد مستني موافقتك');
    }
}
