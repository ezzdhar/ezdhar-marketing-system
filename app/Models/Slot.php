<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Casts\PlainDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Slot extends Model
{
    protected $fillable = ['client_id', 'client_plan_id', 'month', 'date'];

    protected function casts(): array
    {
        return ['month' => PlainDate::class, 'date' => PlainDate::class];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ClientPlan::class, 'client_plan_id');
    }

    public function creative(): HasOne
    {
        return $this->hasOne(Creative::class);
    }

    /** The Content Creator's content for this plan day. */
    public function content(): HasOne
    {
        return $this->hasOne(Content::class);
    }

    /** Slots with no content and no creative, so they may be regenerated after a plan change. */
    public function scopeUnused(Builder $query): Builder
    {
        return $query->whereDoesntHave('creative')->whereDoesntHave('content');
    }
}
