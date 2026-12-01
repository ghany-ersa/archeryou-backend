<?php

namespace App\Models\Concerns;

use App\Models\Club;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToClubCatalog
{
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function scopeVisibleTo(Builder $query, ?int $clubId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('club_id')->when($clubId, fn ($q) => $q->orWhere('club_id', $clubId)));
    }
}
