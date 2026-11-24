<?php

namespace Tests\Feature;

use App\Livewire\Suggestions\Index as Suggestions;
use App\Models\Suggestion;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_suggests_and_only_the_developer_sees_them(): void
    {
        Storage::fake('local');
        $dev = User::factory()->create(['name' => 'الديفلوبر', 'roles' => ['developer']]);
        $writer = User::factory()->contentCreator()->create(['name' => 'ريم']);
        $mod = User::factory()->moderator()->create();
        $lead = User::factory()->lead()->create();

        Livewire::actingAs($writer)->test(Suggestions::class)
            ->call('send')->assertHasErrors('body')
            ->set('body', 'عايزة زرار نسخ للكونتنت كله')
            ->set('image', UploadedFile::fake()->image('shot.png'))
            ->call('send')->assertHasNoErrors()
            ->assertSee('عايزة زرار نسخ');

        $s = Suggestion::firstOrFail();
        $this->assertNotNull($s->image_path);
        Storage::disk('local')->assertExists($s->image_path);
        $this->assertTrue(UserNotification::where('user_id', $dev->id)->where('type', 'suggestion_new')->exists());
        $this->assertFalse(UserNotification::where('user_id', $lead->id)->where('type', 'suggestion_new')->exists());

        // Others don't see it, nor its image.
        Livewire::actingAs($mod)->test(Suggestions::class)->assertDontSee('عايزة زرار نسخ');
        Livewire::actingAs($lead)->test(Suggestions::class)->assertDontSee('عايزة زرار نسخ');
        $this->actingAs($mod)->get(route('suggestions.image', $s))->assertNotFound();
        $this->actingAs($writer)->get(route('suggestions.image', $s))->assertOk();

        // The Developer sees it, marks it and replies; the sender is told.
        $this->actingAs($dev)->get('/')->assertRedirect(route('suggestions.index'));
        $this->actingAs($dev)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($dev)->get(route('suggestions.image', $s))->assertOk();
        Livewire::actingAs($dev)->test(Suggestions::class)
            ->assertSee('عايزة زرار نسخ')
            ->call('open', $s->id)
            ->assertSet('newStatus', 'seen')
            ->set('newStatus', 'planned')->set('reply', 'هيتعمل الأسبوع الجاي')
            ->call('saveReply')->assertHasNoErrors();
        $this->assertSame('planned', $s->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $writer->id)->where('type', 'suggestion_reply')->exists());

        // Non-developers can't use the Developer's actions.
        Livewire::actingAs($lead)->test(Suggestions::class)->call('open', $s->id)->assertForbidden();
    }

    public function test_developer_stands_alone_like_the_team_leader(): void
    {
        $owner = User::factory()->lead()->create(['is_owner' => true]);
        Livewire::actingAs($owner)->test(\App\Livewire\Users\Index::class)
            ->call('create')
            ->set('name', 'ديف')->set('email', 'dev@example.com')->set('roles', ['developer', 'moderator'])->set('password', 'temp-1234')
            ->call('save')->assertHasErrors('roles')
            ->call('create')->call('toggleRole', 'moderator')->call('toggleRole', 'developer')->assertSet('roles', ['developer']);
    }
}
