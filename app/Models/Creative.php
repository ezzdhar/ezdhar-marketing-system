<?php

namespace App\Models;

use App\Casts\PlainDate;
use App\Enums\CreativeStatus;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Creative extends Model
{
    use HasFactory;

    /** A slot this close (in days) that is still not approved is flagged "at risk". */
    public const AT_RISK_DAYS = 2;

    protected $fillable = [
        'client_id', 'slot_id', 'design_id', 'content_id', 'date', 'title', 'design_link', 'caption', 'tov', 'notes',
        'status', 'rejection_reason', 'returned_to', 'admin_id', 'created_by',
        'submitted_at', 'approved_at', 'approved_by', 'published_at', 'published_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => PlainDate::class,
            'status' => CreativeStatus::class,
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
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

    /** The Designer's design this creative uses, if the Admin picked one. */
    public function design(): BelongsTo
    {
        return $this->belongsTo(Design::class);
    }

    /** The Content Creator's content this creative was made from. */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /** Legacy: the Admin who made it, before contents decided the days. */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** Links of the published post, one per platform (keyed by platform when loaded with keyBy). */
    public function posts(): HasMany
    {
        return $this->hasMany(CreativePost::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CreativeEvent::class)->orderByDesc('id');
    }

    public function isExtra(): bool
    {
        return $this->slot_id === null;
    }

    public function hasStatus(CreativeStatus ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    /** Past its day and not published. Computed, never stored. */
    public function isLate(): bool
    {
        return $this->status !== CreativeStatus::Published && $this->date->lt(PlanScheduler::today());
    }

    /** Day is close and the creative is not approved yet. */
    public function isAtRisk(): bool
    {
        return ! $this->isLate()
            && ! $this->hasStatus(CreativeStatus::Approved, CreativeStatus::Published)
            && $this->date->lte(PlanScheduler::today()->addDays(self::AT_RISK_DAYS));
    }

    /** In the Moderators' queue: approved and waiting to be published. */
    public function scopeToPublish(Builder $query): Builder
    {
        return $query->where('status', CreativeStatus::Approved->value);
    }

    public function scopeUnfinished(Builder $query): Builder
    {
        return $query->whereIn('status', CreativeStatus::unfinishedValues());
    }

    public function scopeForMonth(Builder $query, \DateTimeInterface $month): Builder
    {
        $month = CarbonImmutable::instance($month)->startOfMonth();

        return $query->whereBetween('date', [$month->toDateString(), $month->endOfMonth()->toDateString()]);
    }
}
