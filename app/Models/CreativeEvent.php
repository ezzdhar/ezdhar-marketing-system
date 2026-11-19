<?php

namespace App\Models;

use App\Enums\CreativeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreativeEvent extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'created' => 'اتعمل الكرييتف',
        'updated' => 'عدّل الكرييتف',
        'submitted' => 'بعته للموافقة',
        'resubmitted' => 'عدّله وبعته للموافقة تاني',
        'edited_after_approval' => 'عدّله بعد الموافقة فرجع للموافقة',
        'approved' => 'وافق عليه',
        'rejected' => 'رجّعه للتعديل',
        'published' => 'نشره',
        'unpublished' => 'لغى النشر',
        'reassigned' => 'نقل الكرييتف',
    ];

    protected $fillable = ['creative_id', 'user_id', 'type', 'from_status', 'to_status', 'note'];

    protected function casts(): array
    {
        return [
            'from_status' => CreativeStatus::class,
            'to_status' => CreativeStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function creative(): BelongsTo
    {
        return $this->belongsTo(Creative::class);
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
