<?php

namespace App\Models;

use App\Casts\PlainDate;
use App\Enums\ContentStatus;
use App\Enums\CreativeStatus;
use App\Enums\DesignStatus;
use App\Enums\Specialty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A Content Creator's post for one day of a brand: on a plan day (slot_id) or an extra day.
 * Once approved, the Lead gives it to a Designer of its type; the design + text become the
 * day's creative.
 */
class Content extends Model
{
    protected $fillable = [
        'client_id', 'writer_id', 'type', 'date', 'slot_id', 'title', 'body', 'tov', 'references', 'notes',
        'brief', 'requested_by', 'status', 'rejection_reason',
        'submitted_at', 'approved_at', 'approved_by', 'designer_id', 'claimed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => Specialty::class,
            'status' => ContentStatus::class,
            'date' => PlainDate::class,
            'references' => 'array',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(Slot::class);
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'writer_id');
    }

    /** The Lead who asked for it, when it started as a request. */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** The Designer the Lead gave it to. */
    public function designer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'designer_id');
    }

    public function design(): HasOne
    {
        return $this->hasOne(Design::class);
    }

    /** The day's creative, made once the design is approved. */
    public function creative(): HasOne
    {
        return $this->hasOne(Creative::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ContentEvent::class)->orderByDesc('id');
    }

    public function hasStatus(ContentStatus ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    public function isExtra(): bool
    {
        return $this->slot_id === null;
    }

    /** @return list<string> */
    public function referenceList(): array
    {
        return array_values(array_filter((array) ($this->references ?? []), fn ($r) => is_string($r) && $r !== ''));
    }

    /** Where it stands, from the text through the design to publishing. */
    public function stage(): string
    {
        $creative = $this->relationLoaded('creative') ? $this->creative : $this->creative()->first();
        if ($creative && $creative->hasStatus(CreativeStatus::AwaitingApproval, CreativeStatus::Approved, CreativeStatus::Published)) {
            return match ($creative->status) {
                CreativeStatus::AwaitingApproval => 'final_look',
                CreativeStatus::Approved => 'to_publish',
                default => 'published',
            };
        }
        if ($this->status !== ContentStatus::Approved) {
            return $this->status->value;
        }
        $design = $this->relationLoaded('design') ? $this->design : $this->design()->first();

        return match (true) {
            $design === null && $this->designer_id === null => 'unassigned',
            $design === null => 'in_design',
            $design->status === DesignStatus::AwaitingApproval => 'design_review',
            $design->status === DesignStatus::NeedsEdits => 'design_edits',
            default => 'final_look',
        };
    }

    /** label, tone, icon, card classes */
    public const STAGES = [
        'requested' => ['مطلوب كتابته', 'neutral', 'notebook-pen', 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active'],
        'awaiting_approval' => ['الكونتنت مستني الموافقة', 'warning', 'hourglass', 'bg-amber-50 text-amber-900 hover:bg-amber-100'],
        'needs_edits' => ['الكونتنت محتاج تعديل', 'danger', 'message-square-warning', 'bg-danger-light text-danger-darker hover:bg-danger-light-active'],
        'unassigned' => ['مستني ديزاينر', 'warning', 'user-round-search', 'bg-amber-50 text-amber-900 hover:bg-amber-100'],
        'in_design' => ['عند الديزاينر', 'info', 'pen-tool', 'bg-violet-50 text-violet-900 hover:bg-violet-100'],
        'design_review' => ['الديزاين مستني الموافقة', 'warning', 'eye', 'bg-amber-50 text-amber-900 hover:bg-amber-100'],
        'design_edits' => ['الديزاين محتاج تعديل', 'danger', 'message-square-warning', 'bg-danger-light text-danger-darker hover:bg-danger-light-active'],
        'final_look' => ['البصة الأخيرة', 'warning', 'scan-eye', 'bg-amber-50 text-amber-900 hover:bg-amber-100'],
        'to_publish' => ['جاهز للنشر', 'info', 'badge-check', 'bg-blue-50 text-blue-900 hover:bg-blue-100'],
        'published' => ['اتنشر', 'success', 'circle-check-big', 'bg-brand-light text-brand-darker hover:bg-brand-light-active'],
    ];

    /** @return array{0: string, 1: string, 2: string, 3: string} */
    public function stageInfo(): array
    {
        return self::STAGES[$this->stage()];
    }

    /** Past its day and not published. */
    public function isLate(): bool
    {
        return $this->stage() !== 'published' && $this->date->lt(\App\Services\PlanScheduler::today());
    }

    public function isAtRisk(): bool
    {
        return ! $this->isLate()
            && ! in_array($this->stage(), ['to_publish', 'published'], true)
            && $this->date->lte(\App\Services\PlanScheduler::today()->addDays(Creative::AT_RISK_DAYS));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ContentStatus::openValues());
    }

    public function scopeForMonth(Builder $query, \DateTimeInterface $month): Builder
    {
        $month = CarbonImmutable::instance($month)->startOfMonth();

        return $query->whereBetween('date', [$month->toDateString(), $month->endOfMonth()->toDateString()]);
    }

    /** Approved, given to $designer, and its design is not approved yet: their open work. */
    public function scopeDesignWorkOf(Builder $query, User $designer): Builder
    {
        return $query->where('status', ContentStatus::Approved->value)
            ->where('designer_id', $designer->id)
            ->where(fn ($q) => $q->whereDoesntHave('design')->orWhereHas('design', fn ($d) => $d->whereIn('status', DesignStatus::openValues())));
    }
}
