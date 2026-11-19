<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where a published creative lives on one platform (the post's link). */
class CreativePost extends Model
{
    protected $fillable = ['creative_id', 'platform_id', 'url', 'user_id'];

    public function creative(): BelongsTo
    {
        return $this->belongsTo(Creative::class);
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }
}
