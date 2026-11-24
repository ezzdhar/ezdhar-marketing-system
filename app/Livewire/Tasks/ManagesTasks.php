<?php

namespace App\Livewire\Tasks;

use App\Models\Client;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskWorkflow;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/** Lead: send / edit / delete a standalone task, and review what was delivered. */
trait ManagesTasks
{
    public bool $showTaskForm = false;

    #[Locked]
    public ?int $editingTaskId = null;

    public int|string $taskUserId = '';

    public string $taskTitle = '';

    public string $taskDescription = '';

    public int|string $taskClientId = '';

    public string $taskDue = '';

    // Review
    public bool $showTask = false;

    #[Locked]
    public ?int $taskId = null;

    public bool $returningTask = false;

    public string $taskReason = '';

    public function newTask(?int $userId = null): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $this->resetValidation();
        $this->reset('editingTaskId', 'taskTitle', 'taskDescription', 'taskClientId', 'taskDue');
        $this->taskUserId = $userId ?? '';
        $this->showTask = false;
        $this->showTaskForm = true;
    }

    public function editTask(int $id): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $task = Task::findOrFail($id);
        abort_if($task->status === Task::DONE, 403);
        $this->resetValidation();
        $this->editingTaskId = $task->id;
        $this->taskUserId = $task->user_id ?? '';
        $this->taskTitle = $task->title;
        $this->taskDescription = $task->description;
        $this->taskClientId = $task->client_id ?? '';
        $this->taskDue = $task->due_date?->toDateString() ?? '';
        $this->showTask = false;
        $this->showTaskForm = true;
    }

    public function saveTask(TaskWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $this->resetValidation();
        $data = [
            'user_id' => $this->taskUserId, 'title' => $this->taskTitle, 'description' => $this->taskDescription,
            'client_id' => $this->taskClientId, 'due_date' => $this->taskDue,
        ];
        $this->editingTaskId
            ? $workflow->update(Task::findOrFail($this->editingTaskId), auth()->user(), $data)
            : $workflow->create(auth()->user(), $data);

        $this->showTaskForm = false;
        $this->afterTaskChange();
        $this->dispatch('toast', message: $this->editingTaskId ? 'اتحفظ التاسك' : 'اتبعت التاسك');
    }

    public function deleteTask(TaskWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->editingTaskId, 403);
        $workflow->delete(Task::findOrFail($this->editingTaskId), auth()->user());
        $this->showTaskForm = false;
        $this->afterTaskChange();
        $this->dispatch('toast', message: 'اتمسح التاسك');
    }

    #[Computed]
    public function openedTask(): ?Task
    {
        return $this->taskId ? Task::with(['user:id,name', 'client:id,name', 'creator:id,name', 'events.user:id,name'])->find($this->taskId) : null;
    }

    public function openTask(int $id): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $this->resetValidation();
        $this->reset('returningTask', 'taskReason');
        $this->taskId = $id;
        unset($this->openedTask);
        $this->showTask = true;
    }

    public function closeTask(TaskWorkflow $workflow): void
    {
        abort_unless($this->openedTask, 404);
        $workflow->close($this->openedTask, auth()->user());
        $this->showTask = false;
        $this->afterTaskChange();
        $this->dispatch('toast', message: 'اتقفل التاسك ✓');
    }

    public function returnTask(TaskWorkflow $workflow): void
    {
        abort_unless($this->openedTask, 404);
        $this->resetValidation();
        $this->validate(['taskReason' => ['required', 'string', 'max:2000']], ['taskReason.required' => 'اكتب محتاج يتعدّل إيه.']);
        $workflow->sendBack($this->openedTask, auth()->user(), $this->taskReason);
        $this->showTask = false;
        $this->afterTaskChange();
        $this->dispatch('toast', message: 'رجع للموظف، وطلع أول تاسكاته');
    }

    /** People a task can go to: every active employee but the Team Leaders. */
    public function taskPeople(): Collection
    {
        return User::active()->whereDoesntHave('userRoles', fn ($q) => $q->whereIn('role', ['lead', 'developer']))->orderBy('name')->get();
    }

    public function taskClients(): Collection
    {
        return Client::whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
    }

    abstract protected function afterTaskChange(): void;
}
