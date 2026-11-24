<?php

namespace Tests\Feature;

use App\Livewire\Users\Index;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_lead_can_open_employees(): void
    {
        $this->actingAs(User::factory()->contentCreator()->create())->get('/users')->assertForbidden();
        $this->actingAs(User::factory()->moderator()->create())->get('/users')->assertForbidden();
        $this->actingAs(User::factory()->lead()->create())->get('/users')->assertOk();
    }

    public function test_non_lead_cannot_call_actions_directly(): void
    {
        $this->actingAs(User::factory()->contentCreator()->create());

        Livewire::test(Index::class)->assertForbidden();
    }

    public function test_lead_creates_employee_with_temporary_password(): void
    {
        $this->actingAs(User::factory()->lead()->create());

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'لؤلؤة جمال')->set('email', 'Lulu@Example.com')->set('roles', ['content_creator'])->set('password', 'temp-1234')
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('email', 'lulu@example.com')->first();
        $this->assertTrue($user->isContentCreator());
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('temp-1234', $user->password));
    }

    public function test_lead_creates_another_lead_and_lead_stands_alone(): void
    {
        $this->actingAs($khloud = User::factory()->lead()->create(['is_owner' => true]));

        // Picking Team Leader warns about full access.
        Livewire::test(Index::class)->call('create')->call('toggleRole', 'lead')->assertSee('هيبقى عنده كل الصلاحيات');

        // Team Leader can't be combined with other roles.
        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'X')->set('email', 'x@example.com')->set('roles', ['lead', 'moderator'])->set('password', 'temp-1234')
            ->call('save')
            ->assertHasErrors('roles');

        // Picking Team Leader in the form clears the other roles.
        Livewire::test(Index::class)->call('create')->call('toggleRole', 'lead')->assertSet('roles', ['lead']);

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'سارة')->set('email', 'sara@example.com')->set('roles', ['lead'])->set('password', 'temp-1234')
            ->call('save')
            ->assertHasNoErrors();
        $sara = User::where('email', 'sara@example.com')->first();
        $this->assertTrue($sara->isLead());

        // Both reach the Lead pages, and both get the Lead's notifications.
        $this->actingAs($sara->forceFill(['must_change_password' => false]))->get(route('dashboard'))->assertOk();
        $this->assertCount(2, app(\App\Services\Notifier::class)->leads());

        // Another Team Leader can't manage Team Leaders, and nobody manages the owner.
        $omar = User::factory()->lead()->create();
        $this->actingAs($sara);
        Livewire::test(Index::class)->call('confirmDeactivate', $omar->id)->assertForbidden();
        Livewire::test(Index::class)->call('edit', $khloud->id)->assertForbidden();
        $this->assertTrue($sara->canManage(User::factory()->contentCreator()->create()));
        $this->assertFalse($sara->canManage($khloud));

        // Only the owner deactivates and deletes Team Leaders.
        $this->actingAs($khloud);
        Livewire::test(Index::class)->call('confirmDeactivate', $sara->id)->assertSet('openWork', [])->call('deactivate');
        $this->assertFalse($sara->fresh()->active);
        Livewire::test(Index::class)->call('confirmDeleteUser', $sara->id)->call('deleteUser');
        $this->assertNull(User::find($sara->id));
    }

    public function test_employee_can_hold_several_roles_and_a_removed_role_hands_over_its_work(): void
    {
        $this->actingAs(User::factory()->lead()->create());
        $mona = User::factory()->moderator()->create(['name' => 'منى']);
        $other = User::factory()->moderator()->create(['name' => 'تانية']);
        $client = \App\Models\Client::factory()->create();
        $client->syncTeam(['moderator' => [$mona->id]]);

        // Add Content Creator next to Moderator.
        Livewire::test(Index::class)->call('edit', $mona->id)->call('toggleRole', 'content_creator')->call('save')->assertHasNoErrors();
        $mona = $mona->fresh();
        $this->assertTrue($mona->isModerator() && $mona->isContentCreator());
        $this->assertSame(['publishing.index', 'clients.index', 'tasks.index', 'contents.index', 'suggestions.index'], array_column(\App\Support\Navigation::for($mona), 'route'));

        // Remove Moderator: she is the only Moderator on the client → handover first.
        $page = Livewire::test(Index::class)->call('edit', $mona->id)->set('roles', ['content_creator'])->call('save')
            ->assertHasErrors('handover')
            ->assertSet('handoverNeeded.moderator.candidates', [$other->id => $other->name]);
        $this->assertTrue($mona->fresh()->isModerator());

        $page->set('handover.moderator', $other->id)->call('save')->assertHasNoErrors();
        $mona = $mona->fresh();
        $this->assertFalse($mona->isModerator());
        $this->assertTrue($mona->isContentCreator());
        $this->assertTrue($client->hasMember($other, \App\Enums\Role::Moderator));
        $this->assertFalse($client->membersAs(\App\Enums\Role::Moderator)->whereKey($mona->id)->exists());
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $this->actingAs(User::factory()->lead()->create());
        User::factory()->create(['email' => 'taken@example.com']);

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'X')->set('email', 'taken@example.com')->set('password', 'temp-1234')
            ->call('save')
            ->assertHasErrors('email');
    }

    public function test_reset_password_forces_change_and_ends_sessions(): void
    {
        $this->actingAs(User::factory()->lead()->create());
        $admin = User::factory()->contentCreator()->create();

        Livewire::test(Index::class)
            ->call('openReset', $admin->id)
            ->set('newPassword', 'fresh-temp-9')
            ->call('resetPassword')
            ->assertHasNoErrors();

        $admin->refresh();
        $this->assertTrue($admin->must_change_password);
        $this->assertTrue(Hash::check('fresh-temp-9', $admin->password));
    }

    public function test_deactivate_and_reactivate(): void
    {
        $this->actingAs(User::factory()->lead()->create());
        $mod = User::factory()->moderator()->create();

        Livewire::test(Index::class)->call('confirmDeactivate', $mod->id)->call('deactivate');
        $this->assertFalse($mod->fresh()->active);

        Livewire::test(Index::class)->call('activate', $mod->id);
        $this->assertTrue($mod->fresh()->active);
    }

    public function test_lead_account_cannot_be_managed_from_the_list(): void
    {
        $lead = User::factory()->lead()->create();
        $this->actingAs($lead);

        try {
            Livewire::test(Index::class)->call('confirmDeactivate', $lead->id);
            $this->fail('The Lead must not be reachable from the employees list.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            // expected: rendered as a 404 in the app
        }

        $this->assertTrue($lead->fresh()->active);
    }

    public function test_roles_are_assigned_per_client(): void
    {
        $lead = User::factory()->lead()->create();
        $mona = User::factory()->create(['name' => 'منى', 'roles' => ['content_creator', 'moderator']]);
        [$a, $b] = [\App\Models\Client::factory()->create(['name' => 'عميل أ']), \App\Models\Client::factory()->create(['name' => 'عميل ب'])];
        $a->syncTeam(['content_creator' => [$mona->id]]);
        $b->syncTeam(['moderator' => [$mona->id]]);

        $this->assertTrue($a->hasMember($mona, \App\Enums\Role::ContentCreator));
        $this->assertFalse($b->hasMember($mona, \App\Enums\Role::ContentCreator));
        $this->assertTrue($b->hasMember($mona, \App\Enums\Role::Moderator));
        $this->assertFalse(app(\App\Services\ContentWorkflow::class)->canWrite($mona, $b));

        // The client form shows her under the right role on each client.
        $this->actingAs($lead);
        Livewire::test(\App\Livewire\Clients\ClientForm::class)->call('open', $a->id)->assertSet('contentCreatorIds', [$mona->id])->assertSet('moderatorIds', []);
        Livewire::test(\App\Livewire\Clients\ClientForm::class)->call('open', $b->id)->assertSet('contentCreatorIds', [])->assertSet('moderatorIds', [$mona->id]);

        // Her publishing queue covers only the client she moderates.
        $this->actingAs($mona);
        Livewire::test(\App\Livewire\Publishing\Index::class)->assertSet('clientFilter', '')
            ->tap(fn ($c) => $this->assertSame([$b->id => 'عميل ب'], $c->instance()->clientOptions()->all()));
    }

    public function test_an_employee_can_be_deleted_only_once_deactivated_and_their_work_stays(): void
    {
        $this->actingAs($lead = User::factory()->lead()->create());
        $mona = User::factory()->contentCreator()->create(['name' => 'منى']);
        $client = \App\Models\Client::factory()->create();
        $client->syncTeam(['content_creator' => [$mona->id]]);
        $slot = \App\Models\Slot::create(['client_id' => $client->id, 'client_plan_id' => \App\Models\ClientPlan::create(['client_id' => $client->id, 'monthly_count' => 1, 'effective_month' => '2026-11-01', 'start_day' => 1])->id, 'month' => '2026-11-01', 'date' => '2026-11-20']);
        $creative = app(\App\Services\ContentWorkflow::class)->create($client, $mona, ['title' => 'بوست', 'body' => 'x', 'type' => 'graphic'], $slot);

        // Active → refused.
        Livewire::test(Index::class)->call('confirmDeleteUser', $mona->id)->assertSet('showDeleteUser', false);
        $this->assertTrue($mona->fresh()->exists);

        $mona->update(['active' => false]);
        Livewire::test(Index::class)->call('confirmDeleteUser', $mona->id)->assertSet('showDeleteUser', true)->call('deleteUser');

        $this->assertNull(User::find($mona->id));
        $creative->refresh();
        $this->assertNull($creative->writer_id);
        $this->assertSame(1, $creative->events()->count());
        $this->assertNull($creative->events()->where('type', 'submitted')->first()->user_id);
        $this->assertFalse($client->members()->whereKey($mona->id)->exists());
    }

    public function test_lead_deletes_a_platform_and_it_leaves_its_clients(): void
    {
        $this->seed();
        $this->actingAs($lead = User::withRole('lead')->first());
        $lead->update(['must_change_password' => false]);
        $tiktok = \App\Models\Platform::where('name', 'TikTok')->first();
        $client = \App\Models\Client::factory()->create(['name' => 'عميل']);
        $client->platforms()->sync([$tiktok->id, \App\Models\Platform::where('name', 'Instagram')->value('id')]);

        Livewire::test(\App\Livewire\Platforms\Index::class)
            ->call('confirmDelete', $tiktok->id)
            ->assertSee('عميل')
            ->call('delete');

        $this->assertNull(\App\Models\Platform::find($tiktok->id));
        $this->assertSame(['Instagram'], $client->fresh()->platforms->pluck('name')->all());
    }
}
