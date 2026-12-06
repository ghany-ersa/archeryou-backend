<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesAthletes;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The athlete's side of joining and leaving a club (AR-026, AR-049). */
class MyClubController extends Controller
{
    use ResolvesAthletes;

    public function show(Request $request)
    {
        return ['data' => ClubMembership::stateFor($this->athlete($request))];
    }

    /** Lets the app confirm the club name before sending a request. */
    public function lookup(Request $request, string $code)
    {
        $this->athlete($request);
        $club = $this->clubByCode($code);

        return ['data' => $club->only('name', 'city')];
    }

    public function requestJoin(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $athleteId = $this->athlete($request)->id;
        $club = $this->clubByCode($data['code']);

        $athlete = DB::transaction(function () use ($athleteId, $club) {
            // One open request and one membership per athlete; the row lock serialises retries.
            $athlete = Athlete::with('club')->lockForUpdate()->findOrFail($athleteId);
            if ($athlete->club_id !== null) {
                abort(409, $athlete->club_id === $club->id
                    ? "Kamu sudah anggota {$club->name}."
                    : "Kamu masih anggota {$athlete->club->name}. Keluar dulu untuk pindah klub.");
            }

            $athlete->memberships()->where('status', 'pending')
                ->update(['status' => 'cancelled', 'decided_at' => now()]);
            $athlete->memberships()->create(['club_id' => $club->id, 'status' => 'pending', 'requested_at' => now()]);

            return $athlete;
        });

        return response()->json(['data' => ClubMembership::stateFor($athlete)], 201);
    }

    public function cancel(Request $request)
    {
        $athlete = $this->athlete($request);
        $athlete->memberships()->where('status', 'pending')->update(['status' => 'cancelled', 'decided_at' => now()]);

        return ['data' => ClubMembership::stateFor($athlete)];
    }

    /** No approval needed; leaving twice is not an error. */
    public function leave(Request $request)
    {
        $athlete = $this->athlete($request)->fresh();
        if ($athlete->club_id !== null) {
            $athlete->moveToClub(null, 'left', $request->user());
        }

        return ['data' => ClubMembership::stateFor($athlete->refresh())];
    }

    private function clubByCode(string $code): Club
    {
        return Club::where('join_code', Club::normalizeJoinCode($code))->where('join_open', true)->first()
            ?? abort(404, 'Kode klub tidak ditemukan atau sudah tidak berlaku.');
    }
}
