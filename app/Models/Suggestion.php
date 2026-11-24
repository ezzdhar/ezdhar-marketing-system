<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employee's suggestion for the system. Only the Developer sees all of them. */
class Suggestion extends Model
{
    /** label, tone, icon */
    public const STATUSES = [
        'new' => ['جديد', 'warning', 'sparkles'],
        'seen' => ['اتشاف', 'info', 'eye'],
        'planned' => ['هيتعمل', 'info', 'calendar-clock'],
        'done' => ['اتنفذ', 'success', 'circle-check-big'],
        'declined' => ['مش هيتعمل', 'neutral', 'circle-slash'],
    ];

    protected $fillable = ['user_id', 'body', 'image_path', 'status', 'reply', 'replied_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function statusInfo(): array
    {
        return self::STATUSES[$this->status] ?? self::STATUSES['new'];
    }

    public function canBeSeenBy(User $user): bool
    {
        return $user->hasRole(\App\Enums\Role::Developer) || $this->user_id === $user->id;
    }
}
