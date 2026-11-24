<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use App\Services\ClientProgress;
use App\Services\MonthEndReminder;
use App\Services\PlanScheduler;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    /** Designers work from the designs bank only. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('lead', 'moderator'), 403);
    }

    #[Url]
    public string $q = '';

    #[Url]
    public string $status = '';

    #[Url]
    public bool $archived = false;

    /** A status tab leaves the archive (archived clients have no status). */
    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->archived = false;
        unset($this->clients);
    }

    public function toggleArchived(): void
    {
        $this->archived = ! $this->archived;
        $this->status = '';
        unset($this->clients);
    }

    #[On('client-saved')]
    public function refreshList(): void
    {
        unset($this->clients);
    }

    #[Computed]
    public function clients()
    {
        $user = auth()->user();
        $progress = app(ClientProgress::class);

        $clients = Client::query()
            ->visibleTo($user)
            ->when($this->archived && $user->isLead(), fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when($this->q !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->q.'%')->orWhere('field', 'like', '%'.$this->q.'%')))
            ->with('plans')
            ->orderBy('name')
            ->get();
        $all = $progress->forClients($clients->reject->isArchived());
        $clients->each(fn (Client $c) => $c->progress = $all[$c->id] ?? null);

        return $this->status
            ? $clients->filter(fn ($c) => ($c->progress['status'] ?? null) === $this->status)->values()
            : $clients;
    }

    public function render(MonthEndReminder $reminder)
    {
        return view('livewire.clients.index', [
            'showReminder' => auth()->user()->isLead() && $reminder->isDue() && ! $this->archived,
            'daysLeft' => $reminder->daysLeft(),
            'nextMonth' => PlanScheduler::currentMonth()->addMonth(),
        ])->layout('layouts.app')->title('العملاء');
    }
}
