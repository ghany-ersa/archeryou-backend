<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClubSession;
use App\Models\TrainingSession;
use App\Support\Clubs\PertemuanLeaderboard;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Leaderboard of a pertemuan (AR-068): shown to its participants when the coach turned it on. */
class LeaderboardController extends Controller
{
    public function show(Request $request, ClubSession $clubSession)
    {
        $user = $request->user();
        $coach = $this->isCoachOf($request, $clubSession);
        $athlete = $user->athlete;

        if (! $coach) {
            // Another club's pertemuan does not exist for this athlete.
            abort_unless($athlete && $athlete->club_id === $clubSession->club_id, 404);
            abort_unless($clubSession->leaderboard_enabled, 403, 'Peringkat pertemuan ini tidak ditampilkan.');
            abort_unless($this->participates($clubSession, $athlete->id), 403, 'Peringkat hanya untuk peserta pertemuan ini.');
        }

        return ['data' => PertemuanLeaderboard::for($clubSession, $athlete, $coach)];
    }

    /** A coach keeps a doubtful score out of the ranking, or brings it back. */
    public function hide(Request $request, ClubSession $clubSession)
    {
        abort_unless($this->isCoachOf($request, $clubSession), 403, 'Only club coaches and admins.');
        $data = $request->validate([
            'training_session_id' => ['required', 'uuid', Rule::exists('training_sessions', 'id')->where('club_session_id', $clubSession->id)],
            'hidden' => ['required', 'boolean'],
        ]);
        TrainingSession::whereKey($data['training_session_id'])->update(['leaderboard_hidden' => $data['hidden']]);

        return ['data' => PertemuanLeaderboard::for($clubSession, $request->user()->athlete, true)];
    }

    /** The athlete's own choice to hide their name; null goes back to the default by age. */
    public function preference(Request $request)
    {
        $athlete = $request->user()->athlete ?? abort(403, 'User has no athlete profile.');
        $data = $request->validate(['hidden' => ['present', 'nullable', 'boolean']]);
        $athlete->update(['leaderboard_hidden' => $data['hidden']]);

        return ['data' => [
            'hidden' => $athlete->hiddenOnLeaderboard(),
            'hidden_by_default' => $athlete->leaderboard_hidden === null,
        ]];
    }

    private function isCoachOf(Request $request, ClubSession $session): bool
    {
        $user = $request->user();

        return $user->hasRole('coach', 'club_admin') && $user->club_id === $session->club_id;
    }

    /** Open pertemuan: every member; with invitations: the invitees; plus anyone who attended or scored. */
    private function participates(ClubSession $session, int $athleteId): bool
    {
        return ! $session->invitedAthletes()->exists()
            || $session->invitedAthletes()->whereKey($athleteId)->exists()
            || $session->attendances()->where('athlete_id', $athleteId)->exists()
            || $session->trainingSessions()->where('athlete_id', $athleteId)->exists();
    }
}
