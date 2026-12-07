<?php

namespace App\Support\Clubs;

use App\Models\Athlete;
use App\Models\ClubSession;
use App\Models\End;
use App\Models\ScoreAuditLog;
use App\Models\TrainingSession;
use App\Support\Scoring\ProgressStats;
use Illuminate\Support\Collection;

/**
 * The ranking of one pertemuan (AR-068), one group per round template: scores only compare within
 * the same distance, face and arrow count.
 *
 * - Only finished sessions (every end of the template recorded) are ranked; the rest are listed
 *   as still shooting, so someone two ends in does not look beaten.
 * - Several sessions of one athlete on the same round: the best one counts.
 * - Order: total, then 10+X, then X (README). Equal on all three = equal rank (1, 2, 2, 4).
 * - Left out: personal plans (free format), training the club may not see (former members), and
 *   sessions a coach hid; the coach still sees those under `hidden`.
 */
class PertemuanLeaderboard
{
    public const ANONYMOUS = 'Atlet anonim';

    public static function for(ClubSession $pertemuan, ?Athlete $viewer, bool $coach): array
    {
        $sessions = TrainingSession::where('club_session_id', $pertemuan->id)
            ->visibleToClub($pertemuan->club_id)
            ->whereHas('roundTemplate', fn ($q) => $q->whereNull('user_id'))
            ->with(['athlete', 'roundTemplate.scoringProfile:id,zones', 'ends.arrows'])
            ->get();

        $byCoach = End::withTrashed()
            ->whereIn('training_session_id', $sessions->pluck('id'))
            ->whereIn('id', ScoreAuditLog::where('source', 'coach')->select('end_id'))
            ->distinct()->pluck('training_session_id')->flip();

        $rows = $sessions->map(function (TrainingSession $t) use ($viewer, $coach, $byCoach) {
            $stats = ProgressStats::forSession($t);
            $endsDone = $t->ends->filter(fn (End $e) => $e->arrows->isNotEmpty())->count();
            $me = $viewer !== null && $t->athlete_id === $viewer->id;

            return [
                'session' => $t,
                'complete' => $endsDone >= $t->roundTemplate->ends,
                'sort' => [$stats['total'], $stats['tens'], $stats['x']],
                'row' => [
                    'name' => $coach || $me || ! $t->athlete->hiddenOnLeaderboard() ? $t->athlete->name : self::ANONYMOUS,
                    'is_me' => $me,
                    'total' => $stats['total'],
                    'tens' => $stats['tens'],
                    'x' => $stats['x'],
                    'arrows' => $stats['arrows'],
                    'ends_done' => $endsDone,
                    'by_coach' => $byCoach->has($t->id),
                    // Ids only for the viewer's own rows and for coaches: nobody else's training opens.
                    'training_session_id' => $coach || $me ? $t->id : null,
                    'athlete_id' => $coach ? $t->athlete_id : null,
                ],
            ];
        });

        $hidden = $rows->filter(fn ($r) => $r['session']->leaderboard_hidden);
        $groups = $rows->reject(fn ($r) => $r['session']->leaderboard_hidden)
            ->groupBy(fn ($r) => $r['session']->round_template_id)
            ->map(fn (Collection $group) => self::group($group))
            ->sortBy(fn ($g) => [$g['distance_m'], $g['name']])
            ->values();

        return [
            'id' => $pertemuan->id,
            'date' => $pertemuan->date->toDateString(),
            'title' => $pertemuan->title,
            'enabled' => $pertemuan->leaderboard_enabled,
            // Final once the day is over on the server clock (UTC; a few hours after midnight WIB).
            'status' => $pertemuan->date->lt(today()) ? 'final' : 'live',
            'groups' => $groups,
            'hidden' => $coach ? $hidden->map(fn ($r) => [
                ...$r['row'],
                'round_template_code' => $r['session']->roundTemplate->code,
            ])->values() : [],
            'me' => $viewer ? [
                'hidden' => $viewer->hiddenOnLeaderboard(),
                'hidden_by_default' => $viewer->leaderboard_hidden === null,
            ] : null,
        ];
    }

    private static function group(Collection $rows): array
    {
        $template = $rows->first()['session']->roundTemplate;
        $top = max(array_map(fn ($z) => (int) $z['value'], $template->scoringProfile->zones));
        $better = fn ($a, $b) => $b['sort'] <=> $a['sort'];

        // Best finished session per athlete.
        $finished = $rows->where('complete', true)
            ->groupBy(fn ($r) => $r['session']->athlete_id)
            ->map(fn (Collection $mine) => $mine->sort($better)->first())
            ->sort($better)->values();

        $ranked = [];
        foreach ($finished as $i => $r) {
            $tied = $i > 0 && $r['sort'] === $finished[$i - 1]['sort'];
            $rank = $tied ? $ranked[$i - 1]['rank'] : $i + 1;
            $ranked[] = ['rank' => $rank, ...$r['row']];
        }

        $done = $finished->map(fn ($r) => $r['session']->athlete_id)->flip();
        $inProgress = $rows->where('complete', false)
            ->reject(fn ($r) => $done->has($r['session']->athlete_id))
            ->groupBy(fn ($r) => $r['session']->athlete_id)
            ->map(fn (Collection $mine) => $mine->sortByDesc(fn ($r) => [$r['row']['ends_done'], $r['row']['total']])->first())
            ->sortByDesc(fn ($r) => $r['row']['total'])
            ->map(fn ($r) => $r['row'])->values();

        return [
            'round_template_code' => $template->code,
            'name' => $template->name,
            'distance_m' => $template->distance_m,
            'ends' => $template->ends,
            'arrows_per_end' => $template->arrows_per_end,
            'max_score' => $template->ends * $template->arrows_per_end * $top,
            'ranked' => $ranked,
            'in_progress' => $inProgress,
        ];
    }
}
