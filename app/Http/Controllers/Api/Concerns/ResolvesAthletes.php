<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Athlete;
use Illuminate\Http\Request;

trait ResolvesAthletes
{
    /** The athlete profile of the logged in user. */
    protected function athlete(Request $request): Athlete
    {
        return $request->user()->athlete ?? abort(403, 'User has no athlete profile.');
    }

    /** An athlete of the club the logged in coach or club admin belongs to. */
    protected function clubAthlete(Request $request, Athlete $athlete): Athlete
    {
        abort_unless($athlete->club_id === $this->clubId($request), 403, 'Athlete belongs to another club.');

        return $athlete;
    }

    /** The club the logged in coach or club admin may read. */
    protected function clubId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user->hasRole('coach', 'club_admin') && $user->club_id, 403, 'Only club coaches and admins.');

        return $user->club_id;
    }
}
