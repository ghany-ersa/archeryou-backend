<?php

namespace App\Support\Clubs;

use App\Models\Athlete;
use App\Models\ClubSession;
use App\Models\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The coach's daily overview (AR-016): attendance, score trend per athlete and who needs a look.
 * Only training the club may see (AR-023) counts.
 *
 * Scores are compared as a share of the maximum (total ÷ (arrows × top zone value)), so a round
 * on a 1–5 face and one on a 1–10 face sit on the same scale.
 */
class ClubDashboard
{
    /** Days in "this period"; the trend compares it with the same number of days before. */
    public const WINDOW_DAYS = 28;

    /** No training for this long and the athlete shows up under "needs attention". */
    public const INACTIVE_DAYS = 14;

    /** A drop of at least this many percentage points counts as declining. */
    public const DECLINE_POINTS = 3.0;

    /** |change| below this many points with training in both periods counts as flat. */
    public const FLAT_POINTS = 1.0;

    public static function for(int $clubId, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $from = $today->subDays(self::WINDOW_DAYS - 1);
        $previousFrom = $from->subDays(self::WINDOW_DAYS);

        $members = Athlete::where('club_id', $clubId)->orderBy('name')->get(['id', 'name']);
        $sessions = TrainingSession::visibleToClub($clubId)
            ->whereIn('athlete_id', $members->pluck('id'))
            ->with('roundTemplate.scoringProfile:id,zones')
            ->withSum('arrows as arrows_total', 'value')
            ->withCount('arrows as arrows_count')
            ->get(['id', 'athlete_id', 'round_template_id', 'date']);
        $lastDates = $sessions->groupBy('athlete_id')->map(fn (Collection $s) => $s->max('date'));

        $athletes = $members->map(function (Athlete $a) use ($sessions, $lastDates, $from, $previousFrom, $today) {
            $mine = $sessions->where('athlete_id', $a->id)->where('arrows_count', '>', 0);
            $now = self::share($mine->filter(fn ($s) => $s->date->between($from, $today)));
            $before = self::share($mine->filter(fn ($s) => $s->date->between($previousFrom, $from->subDay())));
            $last = $lastDates->get($a->id);
            $idle = $last === null ? null : (int) $last->diffInDays($today);
            $change = $now !== null && $before !== null ? round($now - $before, 1) : null;

            return [
                'athlete_id' => $a->id,
                'name' => $a->name,
                'sessions' => $mine->filter(fn ($s) => $s->date->between($from, $today))->count(),
                'score_pct' => $now,
                'previous_score_pct' => $before,
                'change_pct' => $change,
                'last_session_date' => $last?->toDateString(),
                'days_since_last' => $idle,
                'flag' => match (true) {
                    $idle === null || $idle >= self::INACTIVE_DAYS => 'inactive',
                    $change !== null && $change <= -self::DECLINE_POINTS => 'declining',
                    $change !== null && abs($change) < self::FLAT_POINTS => 'flat',
                    default => null,
                },
            ];
        });

        $pertemuan = ClubSession::where('club_id', $clubId)
            ->whereBetween('date', [$from->toDateString(), $today->toDateString()])
            ->with('attendances:id,club_session_id,status')
            ->orderBy('date')->get();
        $attendance = $pertemuan->map(fn (ClubSession $s) => [
            'id' => $s->id,
            'date' => $s->date->toDateString(),
            'title' => $s->title,
            'present' => $s->attendances->whereIn('status', ['present', 'late'])->count(),
            // Members without a row count as absent, the same default as the attendance screen.
            'total' => max($members->count(), $s->attendances->count()),
        ]);
        $slots = $attendance->sum('total');

        return [
            'window_days' => self::WINDOW_DAYS,
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            'members' => $members->count(),
            'active_7d' => $athletes->filter(fn ($a) => $a['days_since_last'] !== null && $a['days_since_last'] < 7)->count(),
            'sessions' => $athletes->sum('sessions'),
            'attendance_rate' => $slots === 0 ? null : round($attendance->sum('present') / $slots * 100, 1),
            'pertemuan' => $attendance->values()->all(),
            'needs_attention' => $athletes->whereIn('flag', ['inactive', 'declining', 'flat'])
                ->sortBy(fn ($a) => [array_search($a['flag'], ['declining', 'inactive', 'flat'], true), $a['name']])
                ->values()->all(),
            'athletes' => $athletes->values()->all(),
        ];
    }

    /** Percent of the maximum over the given sessions, or null without arrows. */
    private static function share(Collection $sessions): ?float
    {
        $scored = 0;
        $max = 0;
        foreach ($sessions as $s) {
            $top = max(array_map(fn ($z) => (int) $z['value'], $s->roundTemplate->scoringProfile->zones));
            $scored += (int) $s->arrows_total;
            $max += $s->arrows_count * $top;
        }

        return $max === 0 ? null : round($scored / $max * 100, 1);
    }
}
