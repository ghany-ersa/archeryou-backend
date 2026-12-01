<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TargetFace extends Model
{
    public const SHAPES = ['circle' => 'Lingkaran', 'triple' => 'Triple', 'field' => 'Field', 'other' => 'Lainnya'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size_cm' => 'integer'];
    }

    public function roundTemplates(): HasMany
    {
        return $this->hasMany(RoundTemplate::class);
    }
}
