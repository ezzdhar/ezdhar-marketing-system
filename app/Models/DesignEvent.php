<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignEvent extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'submitted' => 'رفع الديزاين',
        'updated' => 'عدّل الديزاين',
        'resubmitted' => 'عدّله وبعته للموافقة تاني',
        'approved' => 'وافق عليه',
        'rejected' => 'طلب تعديل',
        'used' => 'استخدمه في كرييتف',
        'released' => 'شاله من الكرييتف فرجع متاح',
        'reassigned' => 'نقل الديزاين',
    ];

    protected $fillable = ['design_id', 'user_id', 'type', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function design(): BelongsTo
    {
        return $this->belongsTo(Design::class);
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
