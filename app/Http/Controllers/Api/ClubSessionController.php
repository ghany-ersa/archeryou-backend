<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ScopedToUserClub;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\ClubMembership;
use App\Models\ClubSession;
use App\Models\ClubSessionAttendance;
use App\Models\RoundTemplate;
use App\Models\TrainingSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClubSessionController extends Controller
{
    use ScopedToUserClub;

    /** Default window of `index` when no `from`/`to` is given. */
    private const DEFAULT_DAYS = 90;

    /** Assumed for athletes without an attendance row, so the list is always complete. */
    private const DEFAULT_STATUS = 'absent';

    public function index(Request $request)
    {
        $clubId = $this->clubId($request);
        [$from, $to] = $this->range($request);

        $sessions = ClubSession::where('club_id', $clubId)
            ->with(['roundTemplate:id,code', 'attendances:id,club_session_id,status'])
            ->withCount('trainingSessions as athletes_scored')
            ->whereBetween('date', [$from, $to])
            ->orderByDesc('date')->orderByDesc('created_at')
            ->get();

        return ['data' => $sessions->map(fn (ClubSession $s) => [
            'id' => $s->id,
            'date' => $s->date->toDateString(),
            'title' => $s->title,
            'note' => $s->note,
            'round_template_code' => $s->roundTemplate?->code,
            'leaderboard_enabled' => $s->leaderboard_enabled,
            'attendance_summary' => $this->summary($s),
            'athletes_scored' => $s->athletes_scored,
        ])];
    }

    public function store(Request $request)
    {
        $clubId = $this->clubId($request);
        $data = $this->validated($request, ['id' => ['required', 'uuid'], 'date' => ['required', 'date_format:Y-m-d']]);

        // Client-generated id: a coach can create a pertemuan offline, and re-sending it is a no-op.
        $session = ClubSession::firstOrNew(['id' => $data['id']]);
        abort_if($session->exists && $session->club_id !== $clubId, 403, 'Pertemuan belongs to another club.');

        DB::transaction(function () use ($session, $data, $clubId, $request) {
            $session->fill([
                ...$this->attributes($data, $clubId),
                'club_id' => $clubId,
                'created_by' => $session->created_by ?? $request->user()->id,
            ])->save();
            $this->syncInvites($session, $data);
            $this->syncAssignments($session, $data);
        });

        return $this->detail($session);
    }

    public function show(Request $request, ClubSession $clubSession)
    {
        return $this->detail($this->clubSession($request, $clubSession));
    }

    public function update(Request $request, ClubSession $clubSession)
    {
        $this->clubSession($request, $clubSession);
        $data = $this->validated($request, ['date' => ['sometimes', 'date_format:Y-m-d']]);

        DB::transaction(function () use ($clubSession, $data) {
            $clubSession->fill($this->attributes($data, $clubSession->club_id))->save();
            $this->syncInvites($clubSession, $data);
            $this->syncAssignments($clubSession, $data);
        });

        return $this->detail($clubSession);
    }

    public function destroy(Request $request, ClubSession $clubSession)
    {
        $this->clubSession($request, $clubSession);

        // Scores must never disappear with the pertemuan; the coach unlinks them first.
        abort_if($clubSession->trainingSessions()->exists(), 409, 'Masih ada latihan atlet yang tertaut ke pertemuan ini.');

        $clubSession->delete();

        return response()->noContent();
    }

    public function attendance(Request $request, ClubSession $clubSession)
    {
        $this->clubSession($request, $clubSession);

        $data = $request->validate([
            'entries' => ['present', 'array'],
            'entries.*.athlete_id' => ['required', Rule::in($this->roster($clubSession)->pluck('id')->all())],
            'entries.*.status' => ['required', Rule::in(array_keys(ClubSessionAttendance::STATUSES))],
            'entries.*.coach_note' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($data, $clubSession) {
            $athleteIds = array_column($data['entries'], 'athlete_id');
            $clubSession->attendances()->whereNotIn('athlete_id', $athleteIds ?: [0])->delete();

            foreach ($data['entries'] as $entry) {
                $clubSession->attendances()->updateOrCreate(
                    ['athlete_id' => $entry['athlete_id']],
                    ['status' => $entry['status'], 'coach_note' => $entry['coach_note'] ?? null],
                );
            }
        });

        return $this->detail($clubSession);
    }

    /** Read-only list for the athlete's own profile; attendance stays the coach's call. */
    public function mine(Request $request)
    {
        $user = $request->user();

        // A coach without an own athlete profile attends no pertemuan: an empty list, not a 403.
        if (! $user->athlete && $user->hasRole('coach', 'club_admin') && $user->club_id !== null) {
            return ['data' => []];
        }

        $athlete = $user->athlete ?? abort(403, 'User has no athlete profile.');
        [$from, $to] = $this->range($request);

        $sessions = ClubSession::where('club_id', $athlete->club_id)
            ->with([
                'roundTemplate:id,code',
                'attendances' => fn ($q) => $q->where('athlete_id', $athlete->id),
                'assignments' => fn ($q) => $q->where('athlete_id', $athlete->id)->with('roundTemplate:id,code'),
            ])
            // Open to the whole club, or this athlete is invited (AR-005).
            ->where(fn ($q) => $q->doesntHave('invitedAthletes')
                ->orWhereHas('invitedAthletes', fn ($q) => $q->whereKey($athlete->id)))
            ->whereBetween('date', [$from, $to])
            ->orderByDesc('date')->orderByDesc('created_at')
            ->get();

        $scored = TrainingSession::where('athlete_id', $athlete->id)
            ->whereIn('club_session_id', $sessions->pluck('id'))
            ->pluck('id', 'club_session_id');

        return ['data' => $sessions->map(function (ClubSession $s) use ($scored) {
            $mine = $s->attendances->first();

            return [
                'id' => $s->id,
                'date' => $s->date->toDateString(),
                'title' => $s->title,
                'note' => $s->note,
                'round_template_code' => $s->roundTemplate?->code,
                'leaderboard_enabled' => $s->leaderboard_enabled,
                'my_status' => $mine->status ?? self::DEFAULT_STATUS,
                // What the coach set for this athlete (AR-067), else the pertemuan's template.
                'my_round_template_code' => $s->assignments->first()?->roundTemplate?->code ?? $s->roundTemplate?->code,
                'my_coach_note' => $mine->coach_note ?? null,
                'my_training_session_id' => $scored[$s->id] ?? null,
            ];
        })];
    }

    private function detail(ClubSession $session): array
    {
        $session->load(['roundTemplate:id,code', 'attendances', 'assignments.roundTemplate:id,code']);
        $attendances = $session->attendances->keyBy('athlete_id');
        $assigned = $session->assignments->keyBy('athlete_id');

        // Several per athlete when they moved to another distance mid-pertemuan (AR-067).
        $scores = TrainingSession::where('club_session_id', $session->id)
            ->visibleToClub($session->club_id)
            ->with('roundTemplate.scoringProfile:id,zones')
            ->withSum('arrows as arrows_total', 'value')
            ->withCount('arrows as arrows_count')
            ->orderBy('created_at')
            ->get()->groupBy('athlete_id');

        $athletes = $this->roster($session);

        return ['data' => [
            'id' => $session->id,
            'date' => $session->date->toDateString(),
            'title' => $session->title,
            'note' => $session->note,
            'round_template_code' => $session->roundTemplate?->code,
            'leaderboard_enabled' => $session->leaderboard_enabled,
            'invited_athlete_ids' => $session->invitedAthletes()->pluck('athletes.id')->sort()->values(),
            'athlete_templates' => $session->assignments->map(fn ($r) => [
                'athlete_id' => $r->athlete_id, 'round_template_code' => $r->roundTemplate?->code,
            ])->sortBy('athlete_id')->values(),
            'attendance' => $athletes->map(function (Athlete $a) use ($attendances, $scores, $session, $assigned) {
                $row = $attendances->get($a->id);
                $mine = ($scores->get($a->id) ?? collect())->map(fn (TrainingSession $t) => [
                    'training_session_id' => $t->id,
                    'round_template_code' => $t->roundTemplate->code,
                    'total' => (int) $t->arrows_total,
                    'arrows' => $t->arrows_count,
                    'score_pct' => self::scorePct($t),
                ])->values();
                $latest = $mine->last();

                return [
                    'athlete_id' => $a->id,
                    'athlete_name' => $a->name,
                    'member' => $a->club_id === $session->club_id,
                    'status' => $row->status ?? self::DEFAULT_STATUS,
                    'coach_note' => $row->coach_note ?? null,
                    // The round this athlete is meant to shoot: their own, else the pertemuan's.
                    'round_template_code' => $assigned->get($a->id)?->roundTemplate?->code ?? $session->roundTemplate?->code,
                    'assigned' => $assigned->has($a->id),
                    // Latest linked session, as before; `sessions` has all of them.
                    'training_session_id' => $latest['training_session_id'] ?? null,
                    'total' => $latest['total'] ?? null,
                    'arrows' => $latest['arrows'] ?? null,
                    'sessions' => $mine,
                ];
            })->values(),
        ]];
    }

    /** Replace the per-athlete rounds when the request sends them (AR-067). */
    private function syncAssignments(ClubSession $session, array $data): void
    {
        if (! array_key_exists('athlete_templates', $data)) {
            return;
        }
        $rows = collect($data['athlete_templates'] ?? [])->filter(fn ($r) => $r['round_template_code'] !== null);
        $members = Athlete::where('club_id', $session->club_id)->whereIn('id', $rows->pluck('athlete_id'))->count();
        if ($members !== $rows->count()) {
            throw ValidationException::withMessages(['athlete_templates' => 'Hanya anggota klub ini yang bisa diberi jarak.']);
        }
        $templates = RoundTemplate::catalog($session->club_id)->whereIn('code', $rows->pluck('round_template_code'))->pluck('id', 'code');
        if ($unknown = $rows->pluck('round_template_code')->diff($templates->keys())->first()) {
            throw ValidationException::withMessages(['athlete_templates' => "Template ronde {$unknown} tidak ada di katalog klub."]);
        }

        $session->assignments()->delete();
        foreach ($rows as $r) {
            $session->assignments()->create(['athlete_id' => $r['athlete_id'], 'round_template_id' => $templates[$r['round_template_code']]]);
        }
    }

    /** Replace the invite list when the request sends one; only current club members. */
    private function syncInvites(ClubSession $session, array $data): void
    {
        if (! array_key_exists('invited_athlete_ids', $data)) {
            return;
        }
        $ids = array_values(array_unique($data['invited_athlete_ids'] ?? []));
        $members = Athlete::where('club_id', $session->club_id)->whereIn('id', $ids)->count();
        if ($members !== count($ids)) {
            throw ValidationException::withMessages(['invited_athlete_ids' => 'Hanya anggota klub ini yang bisa diundang.']);
        }
        $session->invitedAthletes()->sync($ids);
    }

    /**
     * Who belongs on this pertemuan's list: current members (a coach may fill in a past pertemuan
     * for someone added today), former members who were in the club on its date, and anyone who
     * already has an attendance row. Someone who left keeps the pertemuan they attended.
     */
    private function roster(ClubSession $session)
    {
        $date = $session->date->toDateString();
        $former = ClubMembership::where('club_id', $session->club_id)
            ->whereIn('status', ['left', 'removed'])
            ->whereDate('joined_at', '<=', $date)
            ->whereDate('ended_at', '>', $date)
            ->pluck('athlete_id');

        // An invite list replaces "members on that date" with the invitees (AR-005).
        $invited = $session->invitedAthletes()->pluck('athletes.id');
        $expected = $invited->isNotEmpty() ? $invited
            : Athlete::where('club_id', $session->club_id)->pluck('id')->merge($former);

        return Athlete::whereIn('id', $expected->merge($session->attendances()->pluck('athlete_id'))->unique())
            ->orderBy('name')
            ->get();
    }

    /** `date` is required on create and optional on update; the rest is shared. */
    private function validated(Request $request, array $extra): array
    {
        return $request->validate([
            ...$extra,
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string'],
            'round_template_code' => ['sometimes', 'nullable', 'string'],
            'leaderboard_enabled' => ['sometimes', 'boolean'],
            // null or [] = the whole club.
            'invited_athlete_ids' => ['sometimes', 'nullable', 'array'],
            'invited_athlete_ids.*' => ['integer', 'distinct'],
            // AR-067: the whole list of per-athlete rounds; a null code means "the default".
            'athlete_templates' => ['sometimes', 'nullable', 'array'],
            'athlete_templates.*.athlete_id' => ['required', 'integer', 'distinct'],
            'athlete_templates.*.round_template_code' => ['present', 'nullable', 'string'],
        ]);
    }

    /** Maps the validated body onto columns, resolving the template against the club catalog. */
    private function attributes(array $data, int $clubId): array
    {
        $attributes = array_intersect_key($data, array_flip(['date', 'title', 'note', 'leaderboard_enabled']));

        if (array_key_exists('round_template_code', $data)) {
            $attributes['round_template_id'] = $data['round_template_code'] === null ? null
                : RoundTemplate::catalog($clubId)->where('code', $data['round_template_code'])->value('id')
                    ?? throw ValidationException::withMessages([
                        'round_template_code' => 'Template ronde tidak ada di katalog klub.',
                    ]);
        }

        return $attributes;
    }

    /** Share of the maximum, so totals at different distances and faces read on one scale. */
    private static function scorePct(TrainingSession $t): ?float
    {
        $top = max(array_map(fn ($z) => (int) $z['value'], $t->roundTemplate->scoringProfile->zones));

        return $t->arrows_count === 0 || $top === 0 ? null : round($t->arrows_total / ($t->arrows_count * $top) * 100, 1);
    }

    private function clubSession(Request $request, ClubSession $session): ClubSession
    {
        abort_unless($session->club_id === $this->clubId($request), 403, 'Pertemuan belongs to another club.');

        return $session;
    }

    private function summary(ClubSession $session): array
    {
        $counts = $session->attendances->countBy('status');

        return collect(array_keys(ClubSessionAttendance::STATUSES))
            ->mapWithKeys(fn (string $status) => [$status => $counts->get($status, 0)])
            ->all();
    }

    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [
            $data['from'] ?? today()->subDays(self::DEFAULT_DAYS)->toDateString(),
            $data['to'] ?? today()->toDateString(),
        ];
    }
}
