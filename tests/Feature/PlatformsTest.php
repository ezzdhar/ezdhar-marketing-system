<?php

namespace Tests\Feature;

use App\Livewire\Platforms\Index;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_ten_platforms(): void
    {
        $this->seed();
        $this->assertSame(10, Platform::count());
    }

    public function test_only_lead_can_manage_platforms(): void
    {
        $this->actingAs(User::factory()->moderator()->create())->get('/platforms')->assertForbidden();
    }

    public function test_add_rename_toggle_and_reorder(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->lead()->create());

        Livewire::test(Index::class)->set('newName', 'Telegram')->call('add')->assertHasNoErrors();
        Livewire::test(Index::class)->set('newName', 'Telegram')->call('add')->assertHasErrors('newName');

        $tg = Platform::where('name', 'Telegram')->first();
        Livewire::test(Index::class)->call('startEdit', $tg->id)->set('editingName', 'Telegram Channel')->call('saveEdit');
        $this->assertSame('Telegram Channel', $tg->fresh()->name);

        Livewire::test(Index::class)->call('toggle', $tg->id);
        $this->assertFalse($tg->fresh()->active);

        $first = Platform::ordered()->first();
        Livewire::test(Index::class)->call('move', $first->id, 'down');
        $this->assertSame(2, $first->fresh()->sort);
    }
}
