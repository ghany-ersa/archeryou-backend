<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TargetFace extends Model
{
    public const SHAPES = ['circle' => 'Lingkaran', 'triple' => 'Triple', 'field' => 'Field', 'other' => 'Lainnya'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size_cm' => 'integer'];
    }

    /** How arrows on this face are scored (AR-043). A face without one cannot be picked for a plan. */
    public function scoringProfile(): BelongsTo
    {
        return $this->belongsTo(ScoringProfile::class);
    }

    public function roundTemplates(): HasMany
    {
        return $this->hasMany(RoundTemplate::class);
    }
}
