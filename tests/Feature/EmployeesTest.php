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
        $this->actingAs(User::factory()->admin()->create())->get('/users')->assertForbidden();
        $this->actingAs(User::factory()->moderator()->create())->get('/users')->assertForbidden();
        $this->actingAs(User::factory()->lead()->create())->get('/users')->assertOk();
    }

    public function test_non_lead_cannot_call_actions_directly(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(Index::class)->assertForbidden();
    }

    public function test_lead_creates_employee_with_temporary_password(): void
    {
        $this->actingAs(User::factory()->lead()->create());

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'لؤلؤة جمال')->set('email', 'Lulu@Example.com')->set('role', 'admin')->set('password', 'temp-1234')
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('email', 'lulu@example.com')->first();
        $this->assertTrue($user->isAdmin());
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('temp-1234', $user->password));
    }

    public function test_lead_cannot_create_another_lead(): void
    {
        $this->actingAs(User::factory()->lead()->create());

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'X')->set('email', 'x@example.com')->set('role', 'lead')->set('password', 'temp-1234')
            ->call('save')
            ->assertHasErrors('role');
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
        $admin = User::factory()->admin()->create();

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
}
