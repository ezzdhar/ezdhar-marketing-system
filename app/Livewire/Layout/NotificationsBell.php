<?php

namespace App\Livewire\Layout;

use App\Models\UserNotification;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/** Header bell. Polls every minute (no websockets on shared hosting). */
class NotificationsBell extends Component
{
    #[Computed]
    public function items()
    {
        return auth()->user()->appNotifications()->limit(15)->get();
    }

    #[Computed]
    public function unread(): int
    {
        return auth()->user()->appNotifications()->whereNull('read_at')->count();
    }

    public function open(int $id)
    {
        $note = UserNotification::where('user_id', auth()->id())->findOrFail($id);
        $note->update(['read_at' => $note->read_at ?? now()]);

        if ($note->url) {
            return $this->redirect($note->url, navigate: true);
        }

        unset($this->items, $this->unread);
    }

    #[On('notifications-read')]
    public function refresh(): void
    {
        unset($this->items, $this->unread);
    }

    public function markAllRead(): void
    {
        UserNotification::where('user_id', auth()->id())->whereNull('read_at')->update(['read_at' => now()]);
        unset($this->items, $this->unread);
    }

    public function render()
    {
        return view('livewire.layout.notifications-bell');
    }
}
