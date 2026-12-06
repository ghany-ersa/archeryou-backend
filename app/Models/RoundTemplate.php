<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClubCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoundTemplate extends Model
{
    use BelongsToClubCatalog;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** Shared templates (global or a club's): never anyone's personal training plan. */
    public function scopeCatalog(Builder $query, ?int $clubId): void
    {
        $query->visibleTo($clubId)->whereNull('user_id');
    }

    /** What a user may start a session with: the catalog plus their own active plans (AR-042). */
    public function scopeUsableBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->catalog($user->catalogClubId()))
            ->orWhere(fn (Builder $q) => $q->where('user_id', $user->id)->whereNull('archived_at')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trainingSessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class);
    }

    public function scoringProfile(): BelongsTo
    {
        return $this->belongsTo(ScoringProfile::class);
    }

    public function targetFace(): BelongsTo
    {
        return $this->belongsTo(TargetFace::class);
    }
}
