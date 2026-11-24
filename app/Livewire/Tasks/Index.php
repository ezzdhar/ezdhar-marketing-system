<?php

namespace App\Livewire\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Services\TaskQueue;
use App\Services\TaskWorkflow;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tasks.
 *  Employee: their queue in the Lead's order; only the first is open, the rest wait.
 *            Standalone tasks are delivered here (note / link).
 *  Lead:     every employee's queue at a glance, tasks waiting for review, and new tasks.
 */
class Index extends Component
{
    use ManagesTasks;

    // Employee: a standalone task
    public bool $showMine = false;

    #[Locked]
    public ?int $mineId = null;

    public string $note = '';

    public string $link = '';

    public function mount(): void
    {
        if ($id = (int) request()->query('task')) {
            auth()->user()->isLead() ? $this->openTask($id) : $this->openMine($id);
        }
    }

    // ---- Employee ------------------------------------------------------------

    #[Computed]
    public function queue(): Collection
    {
        return app(TaskQueue::class)->items(auth()->user());
    }

    #[Computed]
    public function waiting(): Collection
    {
        return Task::where('user_id', auth()->id())->where('status', Task::SUBMITTED)->with('client:id,name')->latest('submitted_at')->get();
    }

    #[Computed]
    public function done(): Collection
    {
        return Task::where('user_id', auth()->id())->where('status', Task::DONE)->with('client:id,name')->latest('done_at')->limit(10)->get();
    }

    #[Computed]
    public function mine(): ?Task
    {
        return $this->mineId ? Task::where('user_id', auth()->id())->with(['client:id,name', 'creator:id,name', 'events.user:id,name'])->find($this->mineId) : null;
    }

    public function openMine(int $id): void
    {
        $task = Task::where('user_id', auth()->id())->find($id);
        if (! $task) {
            $this->dispatch('toast', message: 'التاسك ده مش متاح ليك.', type: 'error');

            return;
        }
        $this->resetValidation();
        $this->reset('note', 'link');
        $this->mineId = $task->id;
        unset($this->mine);
        $this->showMine = true;
    }

    public function isMyTurn(string $key): bool
    {
        return app(TaskQueue::class)->isNext(auth()->user(), $key, $this->queue);
    }

    public function submit(TaskWorkflow $workflow): void
    {
        abort_unless($this->mine, 404);
        $this->resetValidation();
        $workflow->submit($this->mine, auth()->user(), $this->note, $this->link);
        $this->showMine = false;
        unset($this->queue, $this->waiting);
        $this->dispatch('toast', message: 'اتسلّم للـ Team Leader');
    }

    // ---- Lead ------------------------------------------------------------------

    /** Every active employee (not Leads) with their queue. */
    #[Computed]
    public function team(): Collection
    {
        $queue = app(TaskQueue::class);
        $submitted = Task::where('status', Task::SUBMITTED)->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');

        return $this->taskPeople()->load('userRoles')->map(fn (User $u) => [
            'user' => $u,
            'items' => $queue->items($u),
            'submitted' => (int) ($submitted[$u->id] ?? 0),
        ]);
    }

    #[Computed]
    public function toReview(): Collection
    {
        return Task::where('status', Task::SUBMITTED)->with(['user:id,name', 'client:id,name'])->orderBy('submitted_at')->get();
    }

    protected function afterTaskChange(): void
    {
        unset($this->team, $this->toReview, $this->openedTask);
    }

    public function render()
    {
        return view('livewire.tasks.index', ['isLead' => auth()->user()->isLead()])
            ->layout('layouts.app')->title(auth()->user()->isLead() ? 'التاسكات' : 'تاسكاتي');
    }
}
