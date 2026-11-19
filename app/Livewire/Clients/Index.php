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
        abort_if(auth()->user()?->isDesigner(), 403);
    }

    #[Url]
    public string $q = '';

    #[Url]
    public string $status = '';

    #[Url]
    public bool $archived = false;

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
            ->get()
            ->map(function (Client $client) use ($progress) {
                $client->progress = $client->isArchived() ? null : $progress->forMonth($client);

                return $client;
            });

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
