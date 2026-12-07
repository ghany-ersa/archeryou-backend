<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Athlete extends Model
{
    protected $guarded = [];

    /** Who and why for the next `club_id` change; set by moveToClub(), not a column. */
    private array $clubChange = [];

    /**
     * `division` (string code) and `division_id` describe the same thing: the string is the
     * original Phase 1 contract that older app versions still read, the id is the relation.
     * Whichever one a writer sets, the other follows.
     */
    protected static function booted(): void
    {
        // Every way `club_id` changes (API, admin panel, seeders) leaves a membership record, so
        // the window a club may see never depends on the caller remembering to write one.
        static::created(function (self $athlete) {
            if ($athlete->club_id !== null) {
                $athlete->recordClubChange();
            }
        });
        static::updated(function (self $athlete) {
            if ($athlete->wasChanged('club_id')) {
                $athlete->recordClubChange();
            }
        });

        static::saving(function (self $athlete) {
            // Age classes read `birth_year`, so a full birth date decides it.
            if ($athlete->isDirty('birth_date') && $athlete->birth_date) {
                $athlete->birth_year = $athlete->birth_date->year;
            }

            if ($athlete->isDirty('division_id') && $athlete->division_id) {
                $athlete->division = Division::whereKey($athlete->division_id)->value('code') ?? $athlete->division;
            } elseif ($athlete->isDirty('division') && $athlete->division) {
                $athlete->division_id = Division::whereRaw('lower(code) = ?', [mb_strtolower($athlete->division)])->value('id')
                    ?? $athlete->division_id;
            } elseif ($athlete->exists && $athlete->isDirty('division_id')) {
                $athlete->division = null;
            }
        });
    }

    protected function casts(): array
    {
        return ['birth_date' => 'date:Y-m-d', 'leaderboard_hidden' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ClubMembership::class);
    }

    /**
     * Join, leave or switch clubs. [endStatus] is how the current membership ends (`left` or
     * `removed`); [request] is the pending row being approved, if any.
     */
    public function moveToClub(?int $clubId, string $endStatus = 'left', ?User $by = null, ?string $note = null, ?ClubMembership $request = null): void
    {
        $this->clubChange = compact('endStatus', 'by', 'note', 'request');
        try {
            $this->club_id = $clubId;
            $this->save();
        } finally {
            $this->clubChange = [];
        }
    }

    private function recordClubChange(): void
    {
        $now = now();
        $by = $this->clubChange['by'] ?? auth()->user();

        $this->memberships()->where('status', 'active')->update([
            'status' => $this->clubChange['endStatus'] ?? 'left',
            'ended_at' => $now,
            'ended_by' => $by?->id,
            'note' => $this->clubChange['note'] ?? null,
        ]);

        // Athlete accounts mirror the club too, so the club catalog follows them in and out.
        if ($this->user?->hasRole('athlete') && $this->user->club_id !== $this->club_id) {
            $this->user->update(['club_id' => $this->club_id]);
        }

        if ($this->club_id === null) {
            return;
        }

        $request = $this->clubChange['request'] ?? null;
        $period = ['status' => 'active', 'joined_at' => $now, 'decided_at' => $now, 'decided_by' => $by?->id];
        $request
            ? $request->update($period)
            : $this->memberships()->create(['club_id' => $this->club_id, 'requested_at' => $now, ...$period]);

        // Other requests are moot once the athlete is in a club.
        $this->memberships()->where('status', 'pending')->update(['status' => 'cancelled', 'decided_at' => $now]);
    }

    public function divisionRef(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'division_id');
    }

    public function trainingSessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ClubSessionAttendance::class);
    }

    /** Below this age a name stays off leaderboards unless the athlete shows it (AR-068). */
    public const LEADERBOARD_SHOW_AGE = 13;

    /** Whether other athletes see this name on a leaderboard: their own choice, else by age. */
    public function hiddenOnLeaderboard(): bool
    {
        return $this->leaderboard_hidden ?? $this->age() < self::LEADERBOARD_SHOW_AGE;
    }

    /** Age by calendar year, not by birthday — the World Archery rule. */
    public function age(?int $referenceYear = null): int
    {
        return ($referenceYear ?? (int) now()->year) - $this->birth_year;
    }

    public function ageClass(?int $referenceYear = null): ?AgeClass
    {
        return AgeClass::forAge($this->age($referenceYear));
    }
}
