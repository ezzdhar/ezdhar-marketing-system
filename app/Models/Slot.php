<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Casts\PlainDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    /**
     * Slots that nothing has been attached to yet, so they may be regenerated after a plan change.
     * Phase 3 narrows this to slots without creatives.
     */
    public function scopeUnused(Builder $query): Builder
    {
        return $query;
    }
}
