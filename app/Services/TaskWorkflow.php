<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Standalone tasks the Lead sends to any employee:
 *
 *   open → (employee, only when it's first in their queue) submitted with a note / link
 *        → (Lead) done, or back to open with a reason (it goes to the top of their queue)
 *
 * The Lead can edit or delete a task until it is done. Every change writes a task_events row.
 */
class TaskWorkflow
{
    public function __construct(private Notifier $notifier, private TaskQueue $queue) {}

    /** @param  array<string, mixed>  $data  user_id, title, description, client_id, due_date */
    public function create(User $by, array $data): Task
    {
        $this->authorize($by->isLead());
        $data = $this->validated($data);

        return DB::transaction(function () use ($by, $data) {
            $task = Task::create($data + ['created_by' => $by->id, 'status' => Task::OPEN]);
            $this->log($task, $by, 'created');
            $this->notifier->send($task->user, 'task_assigned', $by->name.' بعتلك تاسك: "'.$task->title.'"'.($task->client ? ' ('.$task->client->name.')' : ''), $this->url($task));

            return $task;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Task $task, User $by, array $data): Task
    {
        $this->authorize($by->isLead() && $task->status !== Task::DONE);
        $data = $this->validated($data + ['user_id' => $task->user_id]);
        $old = $task->user;

        return DB::transaction(function () use ($task, $by, $data, $old) {
            $task->fill($data);
            if (! $task->isDirty()) {
                return $task;
            }
            $moved = $task->isDirty('user_id');
            $task->save();
            $this->log($task, $by, $moved ? 'reassigned' : 'updated', $moved ? 'من '.($old?->name ?? '—').' إلى '.$task->user->name : null);
            if ($moved) {
                $this->notifier->send($task->user, 'task_assigned', $by->name.' بعتلك تاسك: "'.$task->title.'"', $this->url($task));
            }

            return $task;
        });
    }

    public function delete(Task $task, User $by): void
    {
        $this->authorize($by->isLead() && $task->status !== Task::DONE);
        DB::transaction(function () use ($task) {
            DB::table('task_orders')->where('item', 'task:'.$task->id)->delete();
            $task->delete();
        });
    }

    /** The employee delivers it: a note and/or a link. Only when it's their turn. */
    public function submit(Task $task, User $by, ?string $note, ?string $link): Task
    {
        $note = trim((string) $note) ?: null;
        $link = trim((string) $link) ?: null;

        return DB::transaction(function () use ($task, $by, $note, $link) {
            $task = Task::lockForUpdate()->findOrFail($task->id);
            $this->authorize($task->user_id === $by->id);
            $this->expect($task, Task::OPEN);
            if ($note === null && $link === null) {
                throw ValidationException::withMessages(['note' => 'اكتب إنت عملت إيه أو حط لينك الشغل.']);
            }
            if ($link !== null && (! filter_var($link, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $link))) {
                throw ValidationException::withMessages(['link' => 'اللينك لازم يبدأ بـ https://']);
            }
            $this->queue->assertNext($by, 'task:'.$task->id);

            $task->fill(['status' => Task::SUBMITTED, 'submission_note' => $note, 'submission_link' => $link ? mb_substr($link, 0, 500) : null, 'submitted_at' => now()])->save();
            $this->log($task, $by, 'submitted', $note);
            $this->notifier->send($this->notifier->leads(), 'task_submitted', $by->name.' سلّم "'.$task->title.'"', route('users.tasks', $by->id));

            return $task;
        });
    }

    public function close(Task $task, User $by): Task
    {
        $this->authorize($by->isLead());

        return DB::transaction(function () use ($task, $by) {
            $task = Task::lockForUpdate()->findOrFail($task->id);
            $this->expect($task, Task::SUBMITTED);
            $task->fill(['status' => Task::DONE, 'done_at' => now(), 'return_reason' => null])->save();
            $this->log($task, $by, 'done');
            if ($task->user) {
                $this->notifier->send($task->user, 'task_done', 'الـ Team Leader قفل "'.$task->title.'" ✓', $this->url($task));
            }

            return $task;
        });
    }

    /** Back to the employee with a reason; it goes to the top of their queue. */
    public function sendBack(Task $task, User $by, string $reason): Task
    {
        $this->authorize($by->isLead());
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'اكتب محتاج يتعدّل إيه.']);
        }

        return DB::transaction(function () use ($task, $by, $reason) {
            $task = Task::lockForUpdate()->findOrFail($task->id);
            $this->expect($task, Task::SUBMITTED);
            $task->fill(['status' => Task::OPEN, 'return_reason' => $reason])->save();
            $this->log($task, $by, 'returned', $reason);
            if ($task->user) {
                $this->notifier->send($task->user, 'task_returned', '"'.$task->title.'" رجعلك: '.Str::limit($reason, 140), $this->url($task));
            }

            return $task;
        });
    }

    public function log(Task $task, ?User $by, string $type, ?string $note = null): void
    {
        TaskEvent::create(['task_id' => $task->id, 'user_id' => $by?->id, 'type' => $type, 'note' => $note]);
    }

    public function url(Task $task): string
    {
        return route('tasks.index', ['task' => $task->id]);
    }

    /** @param  array<string, mixed>  $data */
    private function validated(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $user = User::where('active', true)->find((int) ($data['user_id'] ?? 0));
        $client = ! empty($data['client_id']) ? Client::whereNull('archived_at')->find((int) $data['client_id']) : null;
        $due = null;
        if (! empty($data['due_date'])) {
            try {
                $due = CarbonImmutable::parse((string) $data['due_date'])->startOfDay();
            } catch (\Throwable) {
                $due = false;
            }
        }

        $errors = array_filter([
            'user_id' => $user && ! $user->isLead() ? null : 'اختار الموظف.',
            'title' => $title === '' ? 'اكتب عنوان التاسك.' : (mb_strlen($title) > 150 ? 'العنوان طويل.' : null),
            'description' => $description === '' ? 'اكتب المطلوب في التاسك.' : null,
            'client_id' => ! empty($data['client_id']) && ! $client ? 'العميل ده مش موجود.' : null,
            'due_date' => $due === false ? 'التاريخ مش مظبوط.' : null,
        ]);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['user_id' => $user->id, 'title' => $title, 'description' => $description, 'client_id' => $client?->id, 'due_date' => $due ?: null];
    }

    private function expect(Task $task, string $status): void
    {
        if ($task->status !== $status) {
            throw ValidationException::withMessages(['status' => 'التاسك حالته اتغيرت. حدّث الصفحة.']);
        }
    }

    private function authorize(bool $allowed): void
    {
        abort_unless($allowed, 403);
    }
}
