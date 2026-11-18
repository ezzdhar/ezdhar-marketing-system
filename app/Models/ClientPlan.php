<?php

namespace App\Models;

use App\Casts\PlainDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientPlan extends Model
{
    protected $fillable = ['client_id', 'monthly_count', 'effective_month', 'start_day', 'created_by'];

    protected function casts(): array
    {
        return ['effective_month' => PlainDate::class, 'monthly_count' => 'integer', 'start_day' => 'integer'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
