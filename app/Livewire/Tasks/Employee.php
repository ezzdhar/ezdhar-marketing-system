<?php

namespace App\Livewire\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Services\TaskQueue;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Lead: one employee's queue — set the order, send tasks, review what they delivered. */
class Employee extends Component
{
    use ManagesTasks;

    #[Locked]
    public int $userId;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isLead(), 403);
    }

    public function mount(User $user): void
    {
        abort_if($user->isLead(), 404);
        $this->userId = $user->id;
    }

    #[Computed]
    public function employee(): User
    {
        return User::findOrFail($this->userId);
    }

    #[Computed]
    public function queue(): Collection
    {
        return app(TaskQueue::class)->items($this->employee);
    }

    #[Computed]
    public function submitted(): Collection
    {
        return Task::where('user_id', $this->userId)->where('status', Task::SUBMITTED)->with('client:id,name')->orderBy('submitted_at')->get();
    }

    #[Computed]
    public function done(): Collection
    {
        return Task::where('user_id', $this->userId)->where('status', Task::DONE)->with('client:id,name')->latest('done_at')->limit(10)->get();
    }

    public function move(string $key, string $direction, TaskQueue $queue): void
    {
        abort_unless(in_array($direction, ['top', 'up', 'down'], true), 400);
        $queue->move($this->employee, $key, $direction, auth()->user());
        unset($this->queue);
    }

    protected function afterTaskChange(): void
    {
        unset($this->queue, $this->submitted, $this->done, $this->openedTask);
    }

    public function render()
    {
        return view('livewire.tasks.employee')
            ->layout('layouts.app')->title('تاسكات '.$this->employee->name);
    }
}
