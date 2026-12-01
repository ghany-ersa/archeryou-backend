<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class AgeClass extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['min_age' => 'integer', 'max_age' => 'integer'];
    }

    /**
     * The narrowest class an age falls into: several can match (U18 and Umum both fit a
     * 16 year old), so the lowest `sort_order` wins. Pass `$classes` to resolve a whole
     * list of athletes without a query each.
     */
    public static function forAge(int $age, ?Collection $classes = null): ?self
    {
        return ($classes ?? static::orderBy('sort_order')->get())->first(fn (self $c) => $c->matches($age));
    }

    /** Open-ended bounds (null) match any age on that side. */
    public function matches(int $age): bool
    {
        return ($this->min_age === null || $age >= $this->min_age)
            && ($this->max_age === null || $age <= $this->max_age);
    }
}
