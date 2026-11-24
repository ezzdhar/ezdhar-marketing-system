<?php

namespace App\Models;

use App\Casts\PlainDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A standalone task the Lead sends to an employee (e.g. "branding for a client"). */
class Task extends Model
{
    public const OPEN = 'open';

    public const SUBMITTED = 'submitted';

    public const DONE = 'done';

    public const STATUSES = [
        self::OPEN => ['مفتوح', 'info', 'circle-dot'],
        self::SUBMITTED => ['اتسلّم ومستني المراجعة', 'warning', 'hourglass'],
        self::DONE => ['خلص', 'success', 'circle-check-big'],
    ];

    protected $fillable = [
        'user_id', 'client_id', 'created_by', 'title', 'description', 'due_date', 'status',
        'submission_note', 'submission_link', 'return_reason', 'submitted_at', 'done_at',
    ];

    protected function casts(): array
    {
        return ['due_date' => PlainDate::class, 'submitted_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->orderByDesc('id');
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function statusInfo(): array
    {
        return self::STATUSES[$this->status] ?? self::STATUSES[self::OPEN];
    }
}
