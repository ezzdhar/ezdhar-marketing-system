<?php

namespace App\Models;

use App\Enums\DesignStatus;
use App\Enums\Specialty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A Designer's upload for a brand, not tied to a day. Used by at most one creative. */
class Design extends Model
{
    protected $fillable = [
        'client_id', 'designer_id', 'content_id', 'type', 'title', 'link', 'notes',
        'status', 'rejection_reason', 'submitted_at', 'approved_at', 'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => Specialty::class,
            'status' => DesignStatus::class,
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function designer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'designer_id');
    }

    /** The Content Creator's text this design was made for, if any. */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /** The creative that uses this design, once an Admin picked it. */
    public function creative(): HasOne
    {
        return $this->hasOne(Creative::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DesignEvent::class)->orderByDesc('id');
    }

    public function hasStatus(DesignStatus ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    /** Approved and not used by any creative yet: what Admins can pick from. */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', DesignStatus::Approved->value)->whereDoesntHave('creative');
    }

    public function scopeUsed(Builder $query): Builder
    {
        return $query->whereHas('creative');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', DesignStatus::openValues());
    }
}
