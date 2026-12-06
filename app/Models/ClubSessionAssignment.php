<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One athlete's round in a pertemuan when it differs from the pertemuan's default (AR-067). */
class ClubSessionAssignment extends Model
{
    protected $guarded = [];

    public function roundTemplate(): BelongsTo
    {
        return $this->belongsTo(RoundTemplate::class);
    }
}
