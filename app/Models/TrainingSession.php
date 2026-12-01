<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class TrainingSession extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    public function clubSession(): BelongsTo
    {
        return $this->belongsTo(ClubSession::class);
    }

    public function roundTemplate(): BelongsTo
    {
        return $this->belongsTo(RoundTemplate::class);
    }

    public function ends(): HasMany
    {
        return $this->hasMany(End::class)->orderBy('number');
    }

    /** Flattened arrows of every end, for aggregates such as the session total. */
    public function arrows(): HasManyThrough
    {
        return $this->hasManyThrough(Arrow::class, End::class);
    }
}
