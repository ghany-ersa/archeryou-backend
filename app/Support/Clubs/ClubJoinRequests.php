<?php

namespace App\Support\Clubs;

use App\Models\Athlete;
use App\Models\ClubMembership;
use App\Models\ClubSessionAttendance;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deciding join requests (AR-026, AR-027), shared by the coach API and the admin panel so both
 * follow the same rules. Conflicts abort with 409; a wrong claim target is a validation error.
 */
class ClubJoinRequests
{
    /**
     * Admit the athlete into the request's club. With [claimAthleteId] the account is attached to
     * a profile the club already had instead of adding a second one for the same person.
     */
    public static function approve(ClubMembership $membership, User $by, ?int $claimAthleteId = null): Athlete
    {
        return DB::transaction(function () use ($membership, $by, $claimAthleteId) {
            $membership = ClubMembership::lockForUpdate()->findOrFail($membership->id);
            $athlete = Athlete::lockForUpdate()->findOrFail($membership->athlete_id);

            // A second coach approving the same request: already done.
            if (in_array($membership->status, ['active', 'claimed'], true)) {
                return $athlete; // after a claim the row already points at the claimed profile
            }
            abort_unless(
                $membership->status === 'pending' && ClubMembership::open()->whereKey($membership->id)->exists(),
                409, 'Permintaan ini sudah tidak berlaku.',
            );
            abort_if($athlete->club_id !== null, 409, 'Atlet ini sudah masuk klub lain.');

            if ($claimAthleteId === null) {
                $athlete->moveToClub($membership->club_id, by: $by, request: $membership);

                return $athlete;
            }

            $profile = Athlete::lockForUpdate()->whereKey($claimAthleteId)
                ->where('club_id', $membership->club_id)->whereNull('user_id')->first()
                ?? throw ValidationException::withMessages(['claim_athlete_id' => 'Pilih profil anggota klub ini yang belum punya akun.']);

            return self::claim($membership, $athlete, $profile, $by);
        });
    }

    public static function reject(ClubMembership $membership, User $by, ?string $note = null): void
    {
        $updated = ClubMembership::open()->whereKey($membership->id)->update([
            'status' => 'rejected', 'decided_at' => now(), 'decided_by' => $by->id, 'note' => $note,
        ]);
        abort_unless($updated || $membership->refresh()->status === 'rejected', 409, 'Permintaan ini sudah tidak berlaku.');
    }

    /**
     * Moves everything of the self-registered profile onto the club's existing one, then drops
     * the empty duplicate. The athlete's own details win; the club's division stays.
     */
    private static function claim(ClubMembership $request, Athlete $new, Athlete $profile, User $by): Athlete
    {
        TrainingSession::withTrashed()->where('athlete_id', $new->id)->update(['athlete_id' => $profile->id]);
        ClubMembership::where('athlete_id', $new->id)->update(['athlete_id' => $profile->id]);
        ClubSessionAttendance::where('athlete_id', $new->id)
            ->whereNotIn('club_session_id', ClubSessionAttendance::where('athlete_id', $profile->id)->select('club_session_id'))
            ->update(['athlete_id' => $profile->id]);

        $details = [...$new->only('name', 'gender', 'birth_place', 'birth_date'), 'user_id' => $new->user_id];
        $new->delete();
        $profile->fill($details)->save();
        $profile->user?->update(['club_id' => $profile->club_id]);

        $request->update([
            'status' => 'claimed', 'decided_at' => now(), 'decided_by' => $by->id,
            'note' => "Digabung ke profil #{$profile->id}",
        ]);

        return $profile;
    }
}
