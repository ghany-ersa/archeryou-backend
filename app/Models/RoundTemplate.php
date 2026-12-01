<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClubCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoundTemplate extends Model
{
    use BelongsToClubCatalog;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified' => 'boolean'];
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
