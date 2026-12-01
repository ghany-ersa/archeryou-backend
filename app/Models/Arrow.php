<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Arrow extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['idx' => 'integer', 'value' => 'integer', 'is_x' => 'boolean', 'x' => 'float', 'y' => 'float'];
    }

    public function end(): BelongsTo
    {
        return $this->belongsTo(End::class);
    }
}
