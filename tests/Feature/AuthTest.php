<?php

namespace Tests\Feature;

use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_has_no_registration(): void
    {
        $this->get('/login')->assertOk()->assertSee('دخول')->assertDontSee('أنشئ حساب')->assertDontSee('register');
        $this->get('/register')->assertNotFound();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/users')->assertRedirect('/login');
    }

    public function test_each_role_lands_on_its_home(): void
    {
        foreach (['lead' => '/dashboard', 'moderator' => '/publishing', 'contentCreator' => '/contents'] as $role => $home) {
            $user = User::factory()->{$role}()->create(['password' => 'secret-123']);

            Livewire::test(Login::class)
                ->set('email', $user->email)->set('password', 'secret-123')
                ->call('login')
                ->assertRedirect($home);

            auth()->logout();
        }
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'secret-123']);

        Livewire::test(Login::class)
            ->set('email', $user->email)->set('password', 'nope-nope')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create(['password' => 'secret-123']);

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Login::class)->set('email', $user->email)->set('password', 'wrong')->call('login');
        }

        Livewire::test(Login::class)
            ->set('email', $user->email)->set('password', 'secret-123')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'secret-123']);

        Livewire::test(Login::class)
            ->set('email', $user->email)->set('password', 'secret-123')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_deactivated_mid_session_is_signed_out(): void
    {
        $user = User::factory()->moderator()->create();
        $this->actingAs($user);
        $user->update(['active' => false]);

        $this->get('/clients')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_temporary_password_forces_change_before_anything_else(): void
    {
        $user = User::factory()->moderator()->mustChangePassword()->create(['password' => 'temp-pass-1']);
        $this->actingAs($user);

        $this->get('/clients')->assertRedirect('/password/change');
        $this->get('/account')->assertRedirect('/password/change');

        Livewire::test(ChangePassword::class)
            ->set('password', 'temp-pass-1')->set('password_confirmation', 'temp-pass-1')
            ->call('save')
            ->assertHasErrors('password');

        Livewire::test(ChangePassword::class)
            ->set('password', 'my-new-pass')->set('password_confirmation', 'my-new-pass')
            ->call('save')
            ->assertRedirect('/publishing');

        $this->assertFalse($user->fresh()->must_change_password);
        $this->get('/clients')->assertOk();
    }

    public function test_seeded_lead_must_change_password(): void
    {
        $this->seed();

        $lead = User::where('email', 'kholoudmahmoud121@gmail.com')->first();
        $this->assertTrue($lead->isLead());
        $this->assertTrue($lead->must_change_password);

        Livewire::test(Login::class)
            ->set('email', 'kholoudmahmoud121@gmail.com')->set('password', '12345678')
            ->call('login')
            ->assertRedirect('/password/change');
    }
}
