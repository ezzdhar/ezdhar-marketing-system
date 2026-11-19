<?php

namespace Tests\Feature;

use App\Console\Commands\DemoData;
use App\Models\Client;
use App\Models\Creative;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaunchTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_deploy_does_nothing_outside_production(): void
    {
        $this->artisan('app:post-deploy')->expectsOutputToContain('skipping')->assertSuccessful();
    }

    public function test_demo_data_is_created_labelled_and_removed_completely(): void
    {
        $this->seed();

        $this->artisan('app:demo')->assertSuccessful();
        $this->assertSame(3, Client::where('name', 'like', DemoData::PREFIX.'%')->count());
        $this->assertSame(5, User::where('email', 'like', '%'.DemoData::DOMAIN)->count());
        $this->assertGreaterThan(0, Creative::count());

        // Not twice.
        $this->artisan('app:demo')->assertFailed();

        $this->artisan('app:demo --remove')->assertSuccessful();
        $this->assertSame(0, Client::count());
        $this->assertSame(0, Creative::count());
        $this->assertSame(1, User::count()); // the Lead stays
        $this->assertSame(0, UserNotification::count());
    }

    public function test_error_pages_are_in_arabic(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('الصفحة دي مش موجودة');
    }
}
