<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
        return ['date' => 'date:Y-m-d', 'leaderboard_hidden' => 'boolean'];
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

    /**
     * What a club may see (AR-023): sessions of its current members, created on the server while
     * the athlete was a member. Training from before joining, or from a gap between two
     * memberships, stays private. `created_at` and not `date`, because the date can be backdated.
     */
    public function scopeVisibleToClub(Builder $query, int $clubId): Builder
    {
        return $query
            ->whereHas('athlete', fn (Builder $q) => $q->where('club_id', $clubId))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('club_memberships as m')
                ->whereColumn('m.athlete_id', 'training_sessions.athlete_id')
                ->where('m.club_id', $clubId)
                ->whereIn('m.status', ClubMembership::PERIODS)
                ->whereColumn('m.joined_at', '<=', 'training_sessions.created_at')
                ->where(fn ($q) => $q->whereNull('m.ended_at')->orWhereColumn('m.ended_at', '>', 'training_sessions.created_at')));
    }
}
