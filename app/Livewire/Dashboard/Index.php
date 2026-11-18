<?php

namespace App\Livewire\Dashboard;

use App\Models\CreativeEvent;
use App\Services\LeadDashboard;
use App\Services\PlanScheduler;
use Livewire\Attributes\Computed;
use Livewire\Component;

/** Lead's home: this month at a glance, the task list, client progress and latest activity. */
class Index extends Component
{
    public function boot(): void
    {
        abort_unless(auth()->user()?->isLead(), 403);
    }

    #[Computed]
    public function data(): array
    {
        $service = app(LeadDashboard::class);
        $clients = $service->clients();
        $deadlines = $service->deadlines($clients);

        // Late clients first, then the ones with the least published.
        $order = ['late' => 0, 'active' => 1, 'new' => 2, 'complete' => 3];
        $sorted = $clients->sortBy(fn ($c) => [$order[$c->progress['status']], $c->progress['percent'], $c->name])->values();

        return [
            'clients' => $sorted,
            'totals' => $service->totals($clients),
            'late' => collect($deadlines)->where('state', 'late')->count(),
            'atRisk' => collect($deadlines)->where('state', 'at_risk')->count(),
            'tasks' => $service->tasks($clients, $deadlines),
        ];
    }

    #[Computed]
    public function activity()
    {
        return CreativeEvent::with(['user:id,name', 'creative:id,client_id,title,date', 'creative.client:id,name'])
            ->whereHas('creative')
            ->latest('id')
            ->limit(8)
            ->get();
    }

    public function render()
    {
        return view('livewire.dashboard.index', [
            'month' => PlanScheduler::currentMonth(),
            'awaiting' => \App\Models\Creative::where('status', \App\Enums\CreativeStatus::AwaitingApproval->value)->whereHas('client', fn ($q) => $q->active())->count(),
        ])->layout('layouts.app')->title('الرئيسية');
    }
}
