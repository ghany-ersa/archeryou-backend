<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClubCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScoringProfile extends Model
{
    use BelongsToClubCatalog;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['zones' => 'array', 'verified' => 'boolean', 'drawable' => 'boolean'];
    }

    public function roundTemplates(): HasMany
    {
        return $this->hasMany(RoundTemplate::class);
    }
}
