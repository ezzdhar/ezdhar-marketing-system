<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Enums\Specialty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A Content Creator's text for a brand, designed by one Designer once approved. */
class Content extends Model
{
    protected $fillable = [
        'client_id', 'writer_id', 'type', 'title', 'body', 'notes', 'status', 'rejection_reason',
        'submitted_at', 'approved_at', 'approved_by', 'designer_id', 'claimed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => Specialty::class,
            'status' => ContentStatus::class,
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'writer_id');
    }

    /** The Designer who took it. */
    public function designer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'designer_id');
    }

    public function design(): HasOne
    {
        return $this->hasOne(Design::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ContentEvent::class)->orderByDesc('id');
    }

    public function hasStatus(ContentStatus ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    /** Where it stands, for lists: the content's own status until it has a design. */
    public function stage(): string
    {
        if ($this->status !== ContentStatus::Approved) {
            return $this->status->value;
        }
        $design = $this->relationLoaded('design') ? $this->design : $this->design()->first();

        return match (true) {
            $design === null && $this->designer_id === null => 'ready',
            $design === null => 'in_design',
            $design->status === \App\Enums\DesignStatus::Approved => 'done',
            default => 'design_review',
        };
    }

    public const STAGES = [
        'awaiting_approval' => ['مستني الموافقة', 'warning', 'hourglass'],
        'needs_edits' => ['محتاج تعديل', 'danger', 'message-square-warning'],
        'ready' => ['مستني ديزاينر', 'info', 'palette'],
        'in_design' => ['الديزاينر شغال عليه', 'info', 'pen-tool'],
        'design_review' => ['بيتراجع مع الديزاين', 'warning', 'eye'],
        'done' => ['جاهز للأدمن', 'success', 'check-check'],
    ];

    /** Approved, nobody took it yet, no design: what Designers of its type can pick. */
    public function scopeReadyForDesign(Builder $query): Builder
    {
        return $query->where('status', ContentStatus::Approved->value)->whereNull('designer_id')->whereDoesntHave('design');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ContentStatus::openValues());
    }
}
