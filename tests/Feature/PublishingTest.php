<?php

namespace Tests\Feature;

use App\Enums\CreativeStatus;
use App\Livewire\Creatives\CreativeForm;
use App\Livewire\Publishing\Index as Publishing;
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
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Concerns\MakesDays;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    use MakesDays;
    use RefreshDatabase;

    private User $lead;

    private User $mod;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        // Plan of 10 from Nov 1 → days 1, 4, 7, 10, 13, 16, 19, 22, 25, 28. Today is the 19th.
        CarbonImmutable::setTestNow('2026-11-19 10:00:00');
        $this->seed();
        $this->lead = User::withRole('lead')->first();
        $this->lead->update(['must_change_password' => false]);
        $this->mod = User::factory()->moderator()->create(['name' => 'سارة']);
        $this->client = $this->makeClient('أورجانيكو', [$this->mod]);
    }

    private function makeClient(string $name, array $members = []): Client
    {
        $client = Client::factory()->create(['name' => $name]);
        $client->platforms()->sync(Platform::limit(2)->pluck('id'));
        foreach ($members as $m) {
            $client->members()->attach($m->id, ['role' => $m->role->value]);
        }
        app(PlanScheduler::class)->createInitialPlan($client, 10, CarbonImmutable::parse('2026-11-01'), null);
        app(PlanScheduler::class)->ensureMonth($client->fresh(), CarbonImmutable::parse('2026-11-01'));

        return $client->fresh();
    }

    private function workflow(): CreativeWorkflow
    {
        return app(CreativeWorkflow::class);
    }

    private function approved(string $date, string $title, ?Client $client = null): Creative
    {
        $client ??= $this->client;
        $slot = Slot::where('client_id', $client->id)->where('date', $date)->firstOrFail();

        return $this->approvedCreative($client, $slot, data: ['title' => $title, 'body' => 'كابشن '.$title]);
    }

    /** @return array<int, string> a post link for every platform of the client */
    private function links(?Client $client = null): array
    {
        return ($client ?? $this->client)->platforms()->pluck('platforms.id')->mapWithKeys(fn ($id) => [$id => 'https://instagram.com/p/'.$id])->all();
    }

    public function test_only_moderators_open_the_publishing_page(): void
    {
        $this->actingAs($this->lead)->get(route('publishing.index'))->assertForbidden();
        $this->actingAs(User::factory()->contentCreator()->create())->get(route('publishing.index'))->assertForbidden();
        $this->actingAs($this->mod)->get(route('publishing.index'))->assertOk()->assertSee('المنشورات');
        $this->actingAs($this->mod)->get('/')->assertRedirect(route('publishing.index'));
    }

    public function test_queue_splits_today_late_upcoming_and_published(): void
    {
        $today = $this->approved('2026-11-19', 'بوست النهاردة');
        $late = $this->approved('2026-11-16', 'بوست متأخر');
        $upcoming = $this->approved('2026-11-22', 'بوست جاي');
        $done = $this->workflow()->publish($this->approved('2026-11-13', 'بوست اتنشر'), $this->mod, null, $this->links());

        // Not approved yet: not in the queue, but counted as pending today.
        $this->finalLook($this->client, null, '2026-11-19', ['title' => 'مناسبة']);

        // Another client the Moderator is not on.
        $this->approved('2026-11-19', 'عميل تاني', $this->makeClient('تاني'));

        $c = Livewire::actingAs($this->mod)->test(Publishing::class)
            ->assertSet('tab', 'today')
            ->assertSee('بوست النهاردة')
            ->assertDontSee('بوست متأخر')
            ->assertDontSee('عميل تاني')
            ->assertSee('نسخ الكابشن')
            ->assertSee('لسه ما اتوافقش');
        $this->assertSame(['today' => 1, 'late' => 1, 'upcoming' => 1], $c->get('counts'));
        $this->assertSame(1, $c->get('todayPending'));

        $c->call('setTab', 'late')->assertSee('بوست متأخر')->assertDontSee('بوست النهاردة');
        $c->call('setTab', 'upcoming')->assertSee('بوست جاي');
        $c->call('setTab', 'published')->assertSee('بوست اتنشر')->assertSee('سارة');
    }

    public function test_late_tab_opens_first_when_nothing_is_due_today(): void
    {
        $this->approved('2026-11-16', 'بوست متأخر');

        Livewire::actingAs($this->mod)->test(Publishing::class)->assertSet('tab', 'late')->assertSee('بوست متأخر');
    }

    public function test_moderator_confirms_publish_and_the_team_and_lead_are_notified(): void
    {
        $c = $this->approved('2026-11-19', 'بوست النهاردة');

        Livewire::actingAs($this->mod)->test(Publishing::class)
            ->call('open', $c->id)
            ->assertSet('showItem', true)
            ->assertSee('تم النشر')
            // Every platform needs the link of the post.
            ->call('publishCreative')
            ->assertHasErrors(array_map(fn ($id) => 'postUrls.'.$id, array_keys($this->links())))
            ->set('postUrls', [array_key_first($this->links()) => 'https://instagram.com/p/1'])
            ->call('publishCreative')
            ->assertHasErrors('postUrls.'.array_key_last($this->links()))
            ->set('postUrls', $this->links())
            ->call('publishCreative')
            ->assertHasNoErrors()
            ->assertSet('showItem', false)
            ->assertSet('counts', ['today' => 0, 'late' => 0, 'upcoming' => 0]);

        $c->refresh();
        $this->assertSame(CreativeStatus::Published, $c->status);
        $this->assertSame($this->mod->id, $c->published_by);
        $this->assertSame($this->links(), $c->posts()->pluck('url', 'platform_id')->all());

        // The Lead sees the links on the creative.
        Livewire::actingAs($this->lead)->test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', $c->id)->assertSee('لينكات البوست بعد النشر')->assertSee('https://instagram.com/p/');
        $this->assertNotNull($c->published_at);
        $this->assertSame('published', $c->events()->first()->type);
        $this->assertTrue(UserNotification::where('user_id', $this->dayWriter->id)->where('type', 'creative_published')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->dayDesigner->id)->where('type', 'creative_published')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('type', 'creative_published')->exists());

        // Counts as published in the client's progress.
        $this->assertSame(1, app(ClientProgress::class)->forMonth($this->client->fresh())['published']);

        // Published creatives are read-only.
        $this->assertFalse($this->workflow()->canEdit($this->lead, $c));
    }

    public function test_only_the_clients_moderators_publish_and_only_approved_creatives(): void
    {
        $c = $this->approved('2026-11-19', 'بوست');
        $otherMod = User::factory()->moderator()->create();

        foreach ([$this->lead, $this->dayWriter, $otherMod] as $user) {
            try {
                $this->workflow()->publish($c, $user);
                $this->fail('Publishing should be refused for '.$user->role->value);
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        // A Moderator cannot open another client's creative from the queue either.
        Livewire::actingAs($otherMod)->test(Publishing::class)->call('open', $c->id)->assertSet('showItem', false);

        // Not approved → refused with a message.
        $draft = $this->finalLook($this->client, Slot::where('client_id', $this->client->id)->where('date', '2026-11-25')->first());
        $this->expectException(ValidationException::class);
        $this->workflow()->publish($draft, $this->mod);
    }

    public function test_publish_is_refused_if_the_lead_edited_it_meanwhile(): void
    {
        $c = $this->approved('2026-11-19', 'بوست');

        $component = Livewire::actingAs($this->mod)->test(Publishing::class)->call('open', $c->id);

        // The Lead edits after approval → back to the final look.
        $this->workflow()->update($c, $this->lead, ['caption' => 'كابشن جديد']);

        $component->call('publishCreative')->assertHasErrors('status');
        $this->assertSame(CreativeStatus::AwaitingApproval, $c->fresh()->status);
    }

    public function test_moderator_can_publish_from_the_client_page_too(): void
    {
        $c = $this->approved('2026-11-19', 'بوست');

        Livewire::actingAs($this->mod)->test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', $c->id)
            ->assertSee('تم النشر')
            ->set('postUrls', $this->links())
            ->call('publishCreative')
            ->assertHasNoErrors()
            ->assertSet('show', false)
            ->assertDispatched('creative-saved');

        $this->assertSame(CreativeStatus::Published, $c->fresh()->status);
    }

    public function test_lead_undoes_publish_and_it_returns_to_the_moderator_queue(): void
    {
        $c = $this->workflow()->publish($this->approved('2026-11-19', 'بوست'), $this->mod, null, $this->links());

        // Only the Lead.
        try {
            $this->workflow()->unpublish($c, $this->mod);
            $this->fail('Moderator should not undo publish');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        Livewire::actingAs($this->lead)->test(CreativeForm::class, ['clientId' => $this->client->id])
            ->call('open', $c->id)
            ->assertSee('إلغاء النشر')
            ->set('unpublishing', true)
            ->set('unpublishNote', 'اتأكد بالغلط، لسه ما نزلش')
            ->call('unpublishCreative')
            ->assertHasNoErrors()
            ->assertSet('show', false);

        $c->refresh();
        $this->assertSame(CreativeStatus::Approved, $c->status);
        $this->assertNull($c->published_at);
        $this->assertNull($c->published_by);
        $event = $c->events()->first();
        $this->assertSame('unpublished', $event->type);
        $this->assertSame('اتأكد بالغلط، لسه ما نزلش', $event->note);
        $this->assertSame($this->lead->id, $event->user_id);
        $this->assertTrue(UserNotification::where('user_id', $this->mod->id)->where('type', 'creative_unpublished')->exists());

        Livewire::actingAs($this->mod)->test(Publishing::class)->assertSee('بوست');
    }

    public function test_notification_link_opens_the_creative_in_the_queue(): void
    {
        $c = $this->approved('2026-11-22', 'بوست جاي');

        $this->actingAs($this->mod)->get(route('publishing.index', ['creative' => $c->id]))
            ->assertOk()->assertSee('نشر الكرييتف');
    }
}
