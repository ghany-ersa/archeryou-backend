<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ScopedToUserClub;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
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

        $session->fill([
            ...$this->attributes($data, $clubId),
            'club_id' => $clubId,
            'created_by' => $session->created_by ?? $request->user()->id,
        ])->save();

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

        $clubSession->fill($this->attributes($data, $clubSession->club_id))->save();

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
            'entries.*.athlete_id' => ['required', Rule::exists('athletes', 'id')->where('club_id', $clubSession->club_id)],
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
        $athlete = $request->user()->athlete ?? abort(403, 'User has no athlete profile.');
        [$from, $to] = $this->range($request);

        $sessions = ClubSession::where('club_id', $athlete->club_id)
            ->with(['roundTemplate:id,code', 'attendances' => fn ($q) => $q->where('athlete_id', $athlete->id)])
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
                'my_status' => $mine->status ?? self::DEFAULT_STATUS,
                'my_coach_note' => $mine->coach_note ?? null,
                'my_training_session_id' => $scored[$s->id] ?? null,
            ];
        })];
    }

    private function detail(ClubSession $session): array
    {
        $session->load(['roundTemplate:id,code', 'attendances']);
        $attendances = $session->attendances->keyBy('athlete_id');

        $scores = TrainingSession::where('club_session_id', $session->id)
            ->withSum('arrows as arrows_total', 'value')
            ->withCount('arrows as arrows_count')
            ->get()->keyBy('athlete_id');

        $athletes = Athlete::where('club_id', $session->club_id)->orderBy('name')->get();

        return ['data' => [
            'id' => $session->id,
            'date' => $session->date->toDateString(),
            'title' => $session->title,
            'note' => $session->note,
            'round_template_code' => $session->roundTemplate?->code,
            'attendance' => $athletes->map(function (Athlete $a) use ($attendances, $scores) {
                $row = $attendances->get($a->id);
                $score = $scores->get($a->id);

                return [
                    'athlete_id' => $a->id,
                    'athlete_name' => $a->name,
                    'status' => $row->status ?? self::DEFAULT_STATUS,
                    'coach_note' => $row->coach_note ?? null,
                    'training_session_id' => $score?->id,
                    'total' => $score ? (int) $score->arrows_total : null,
                    'arrows' => $score?->arrows_count,
                ];
            })->values(),
        ]];
    }

    /** `date` is required on create and optional on update; the rest is shared. */
    private function validated(Request $request, array $extra): array
    {
        return $request->validate([
            ...$extra,
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string'],
            'round_template_code' => ['sometimes', 'nullable', 'string'],
        ]);
    }

    /** Maps the validated body onto columns, resolving the template against the club catalog. */
    private function attributes(array $data, int $clubId): array
    {
        $attributes = array_intersect_key($data, array_flip(['date', 'title', 'note']));

        if (array_key_exists('round_template_code', $data)) {
            $attributes['round_template_id'] = $data['round_template_code'] === null ? null
                : RoundTemplate::visibleTo($clubId)->where('code', $data['round_template_code'])->value('id')
                    ?? throw ValidationException::withMessages([
                        'round_template_code' => 'Template ronde tidak ada di katalog klub.',
                    ]);
        }

        return $attributes;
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
