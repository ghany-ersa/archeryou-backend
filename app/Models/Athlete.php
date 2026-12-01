<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Athlete extends Model
{
    protected $guarded = [];

    /**
     * `division` (string code) and `division_id` describe the same thing: the string is the
     * original Phase 1 contract that older app versions still read, the id is the relation.
     * Whichever one a writer sets, the other follows.
     */
    protected static function booted(): void
    {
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
        return ['birth_date' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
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
