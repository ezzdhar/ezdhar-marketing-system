<?php

namespace App\Livewire\Notifications;

use App\Models\UserNotification;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Everyone: all of my notifications (the header bell shows only the latest 15). */
class Index extends Component
{
    use WithPagination;

    #[Url]
    public bool $unread = false;

    public function updatedUnread(): void
    {
        $this->resetPage();
    }

    public function open(int $id)
    {
        $note = UserNotification::where('user_id', auth()->id())->findOrFail($id);
        $note->update(['read_at' => $note->read_at ?? now()]);

        if ($note->url) {
            return $this->redirect($note->url, navigate: true);
        }
    }

    public function markAllRead(): void
    {
        UserNotification::where('user_id', auth()->id())->whereNull('read_at')->update(['read_at' => now()]);
        $this->dispatch('notifications-read');
    }

    public function render()
    {
        $notes = auth()->user()->appNotifications()
            ->when($this->unread, fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('id')
            ->simplePaginate(30);

        return view('livewire.notifications.index', [
            'notes' => $notes,
            'unreadCount' => auth()->user()->appNotifications()->whereNull('read_at')->count(),
        ])->layout('layouts.app')->title('الإشعارات');
    }
}
