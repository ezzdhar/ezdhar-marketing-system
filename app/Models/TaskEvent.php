<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskEvent extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'created' => 'بعت التاسك',
        'updated' => 'عدّل التاسك',
        'submitted' => 'سلّم التاسك',
        'returned' => 'رجّعه بسبب',
        'done' => 'قفل التاسك',
        'reassigned' => 'نقل التاسك',
    ];

    protected $fillable = ['task_id', 'user_id', 'type', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->type] ?? $this->type;
    }
}
