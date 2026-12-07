<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClubSession extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'leaderboard_enabled' => 'boolean'];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function roundTemplate(): BelongsTo
    {
        return $this->belongsTo(RoundTemplate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ClubSessionAttendance::class);
    }

    /** Invited athletes (AR-005). Empty means the whole club is expected. */
    public function invitedAthletes(): BelongsToMany
    {
        return $this->belongsToMany(Athlete::class, 'club_session_invitations')->withTimestamps();
    }

    /** Per-athlete rounds (AR-067); athletes without one shoot the pertemuan's template. */
    public function assignments(): HasMany
    {
        return $this->hasMany(ClubSessionAssignment::class);
    }

    public function trainingSessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class);
    }
}
