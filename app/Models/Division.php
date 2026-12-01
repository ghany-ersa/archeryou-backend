<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Division extends Model
{
    protected $guarded = [];

    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }
}
