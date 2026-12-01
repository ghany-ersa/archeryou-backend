<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Athlete;
use Illuminate\Http\Request;

trait ScopedToUserClub
{
    /** The club a coach or club admin may act on. Any other role gets a 403. */
    protected function clubId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user->hasRole('coach', 'club_admin') && $user->club_id, 403, 'Only club coaches and admins.');

        return $user->club_id;
    }

    protected function clubAthlete(Request $request, Athlete $athlete): Athlete
    {
        abort_unless($athlete->club_id === $this->clubId($request), 403, 'Athlete belongs to another club.');

        return $athlete;
    }
}
