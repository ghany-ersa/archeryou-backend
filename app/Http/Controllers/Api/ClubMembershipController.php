<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ScopedToUserClub;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubMembership;
use App\Support\Clubs\ClubJoinRequests;
use Illuminate\Http\Request;

/** The coach's side: join requests, removing members, the join code (AR-026, AR-027, AR-049). */
class ClubMembershipController extends Controller
{
    use ScopedToUserClub;

    public function requests(Request $request)
    {
        $clubId = $this->clubId($request);
        $profiles = Athlete::where('club_id', $clubId)->whereNull('user_id')
            ->withCount(['trainingSessions', 'attendances'])->get();

        return ['data' => ClubMembership::open()->where('club_id', $clubId)
            ->with('athlete.user')->orderBy('requested_at')->get()
            ->map(fn (ClubMembership $m) => [
                'id' => $m->id,
                'requested_at' => $m->requested_at->toIso8601ZuluString(),
                'athlete' => [
                    ...$m->athlete->only('id', 'name', 'gender', 'birth_place', 'birth_year'),
                    'birth_date' => $m->athlete->birth_date?->toDateString(),
                    // Enough to recognise someone at the range, not enough to call a stranger.
                    'phone_last4' => $m->athlete->user?->phone ? substr($m->athlete->user->phone, -4) : null,
                ],
                'claimable' => $profiles->filter(fn (Athlete $p) => self::looksLike($m->athlete, $p))
                    ->map(fn (Athlete $p) => [
                        ...$p->only('id', 'name', 'birth_year'),
                        'sessions_count' => $p->training_sessions_count,
                        'attendances_count' => $p->attendances_count,
                    ])->values(),
            ])];
    }

    /**
     * Admit the athlete. With `claim_athlete_id` the account is attached to a profile the club
     * already had (AR-027) instead of adding a second one for the same person.
     */
    public function approve(Request $request, ClubMembership $membership)
    {
        $this->ownRequest($request, $membership);
        $data = $request->validate(['claim_athlete_id' => ['nullable', 'integer']]);
        $by = $request->user();

        $result = ClubJoinRequests::approve($membership, $by, $data['claim_athlete_id'] ?? null);

        return ['data' => [
            ...$result->only('id', 'name'),
            'status' => 'active',
        ]];
    }

    public function reject(Request $request, ClubMembership $membership)
    {
        $this->ownRequest($request, $membership);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        ClubJoinRequests::reject($membership, $request->user(), $data['note'] ?? null);

        return response()->noContent();
    }

    public function remove(Request $request, Athlete $athlete)
    {
        $this->clubAthlete($request, $athlete);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        $athlete->moveToClub(null, 'removed', $request->user(), $data['note'] ?? null);

        return response()->noContent();
    }

    public function joinCode(Request $request)
    {
        return ['data' => $this->code(Club::findOrFail($this->clubId($request)))];
    }

    /** The old code stops working at once; requests already sent stay. */
    public function rotateJoinCode(Request $request)
    {
        $club = Club::findOrFail($this->clubId($request));
        $club->update(['join_code' => Club::newJoinCode()]);

        return ['data' => $this->code($club)];
    }

    public function updateJoinCode(Request $request)
    {
        $club = Club::findOrFail($this->clubId($request));
        $request->validate(['open' => ['required', 'boolean']]);
        $club->update(['join_open' => $request->boolean('open')]);

        return ['data' => $this->code($club)];
    }

    private function code(Club $club): array
    {
        return ['code' => $club->join_code, 'open' => $club->join_open, 'club_name' => $club->name];
    }

    /** 404 rather than 403 for another club's request: its existence is not this coach's business. */
    private function ownRequest(Request $request, ClubMembership $membership): int
    {
        $clubId = $this->clubId($request);
        abort_unless($membership->club_id === $clubId, 404);

        return $clubId;
    }

    /** Same birth year and a shared name word: a hint for the coach, never a decision. */
    private static function looksLike(Athlete $a, Athlete $b): bool
    {
        if ($a->birth_year !== $b->birth_year) {
            return false;
        }
        $words = fn (string $name) => array_filter(preg_split('/\s+/', mb_strtolower(trim($name))), fn ($w) => mb_strlen($w) >= 3);

        return (bool) array_intersect($words($a->name), $words($b->name));
    }
}
