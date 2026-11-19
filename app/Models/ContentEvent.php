<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentEvent extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'submitted' => 'كتب الكونتنت',
        'updated' => 'عدّل الكونتنت',
        'resubmitted' => 'عدّله وبعته للموافقة تاني',
        'approved' => 'وافق عليه',
        'rejected' => 'طلب تعديل',
        'claimed' => 'بدأ يشتغل على الديزاين',
        'unclaimed' => 'ساب الديزاين',
        'designed' => 'رفع الديزاين',
        'reassigned' => 'نقل الكونتنت',
        'requested' => 'طلب الكونتنت',
        'assigned' => 'غيّر الديزاينر',
        'moved' => 'غيّر اليوم',
    ];

    protected $fillable = ['content_id', 'user_id', 'type', 'note'];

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
