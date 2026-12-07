<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesAthletes;
use App\Http\Controllers\Controller;
use App\Http\Resources\EndResource;
use App\Http\Resources\TrainingSessionResource;
use App\Models\Athlete;
use App\Models\ClubSession;
use App\Models\End;
use App\Models\RoundTemplate;
use App\Models\ScoreAuditLog;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\Scoring\EndScorer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TrainingSessionController extends Controller
{
    use ResolvesAthletes;

    /** Payload caps, so one request can never ask the server for unbounded work. */
    public const MAX_SESSIONS = 200;

    public const MAX_ENDS = 200;

    public function index(Request $request)
    {
        $request->validate(['updated_since' => ['nullable', 'date']]);
        $serverTime = now()->utc()->toIso8601ZuluString();
        $since = $request->query('updated_since');

        // A coach without an own athlete profile has no sessions of their own: an empty list, not a 403.
        if (! $request->user()->athlete && $this->isCoach($request)) {
            return TrainingSessionResource::collection(collect())
                ->additional(['server_time' => $serverTime, 'deleted_ids' => []]);
        }

        $athlete = $this->athlete($request);

        $sessions = $athlete->trainingSessions()
            ->with(TrainingSessionResource::WITH)
            ->when($since, fn ($q, $v) => $q->where('updated_at', '>=', Carbon::parse($v)->utc()))
            ->orderBy('updated_at')
            ->get();

        // Tombstones so a device can drop sessions deleted elsewhere. A full pull (no updated_since)
        // returns all of them, since that device may hold any of the deleted sessions.
        $deleted = $athlete->trainingSessions()->onlyTrashed()
            ->when($since, fn ($q, $v) => $q->where('deleted_at', '>=', Carbon::parse($v)->utc()))
            ->orderBy('deleted_at')
            ->pluck('id');

        return TrainingSessionResource::collection($sessions)
            ->additional(['server_time' => $serverTime, 'deleted_ids' => $deleted]);
    }

    /**
     * Starts a session. The client picks the UUID, so a retried request returns the session it
     * already created instead of making a second one.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        // A coach who sends no athlete_id is training themselves, so they take the athlete path.
        $coach = $this->isCoach($request) && $request->filled('athlete_id');
        if ($coach) {
            // AR-017: a coach starts a session for a member, always inside a pertemuan of the club.
            $request->validate(['athlete_id' => ['required', 'integer', Rule::exists('athletes', 'id')->where('club_id', $user->club_id)]]);
            $athlete = Athlete::findOrFail($request->integer('athlete_id'));
            $catalog = RoundTemplate::catalog($user->club_id);
        } else {
            $athlete = $user->athlete ?? ($this->isCoach($request) ? $this->coachOwnProfile($user) : $this->athlete($request));
            $catalog = RoundTemplate::usableBy($user);
        }

        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'round_template_code' => ['required', 'string', Rule::in((clone $catalog)->pluck('code'))],
            'club_session_id' => [$coach ? 'required' : 'nullable', 'uuid', Rule::exists('club_sessions', 'id')->where('club_id', $athlete->club_id)],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $coach && isset($data['club_session_id'])) {
            $this->ensureTodaysPertemuan($data['club_session_id'], $data['date']);
        }

        $existing = TrainingSession::withTrashed()->find($data['id']);
        if ($existing) {
            abort_if($existing->athlete_id != $athlete->id, 403, 'Training session belongs to another athlete.');
            abort_if($existing->trashed(), 410, 'Latihan ini sudah dihapus.');

            return TrainingSessionResource::make($existing->load(TrainingSessionResource::WITH));
        }

        $session = TrainingSession::create([
            'id' => $data['id'],
            'athlete_id' => $athlete->id,
            'round_template_id' => $catalog->where('code', $data['round_template_code'])->value('id'),
            'club_session_id' => $data['club_session_id'] ?? null,
            'date' => $data['date'],
            'note' => $data['note'] ?? null,
        ]);

        return TrainingSessionResource::make($session->load(TrainingSessionResource::WITH))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, string $session)
    {
        return TrainingSessionResource::make($this->ownedSession($request, $session)->load(TrainingSessionResource::WITH));
    }

    /**
     * Writes one end. The server is the only writer, so a stale edit is refused instead of merged:
     * `base_version` must equal the stored version (0 or null for an end that does not exist yet)
     * and the stored version becomes `base_version + 1`. Resending a request that was already
     * applied returns the stored end, so a client may retry after losing the response.
     */
    public function putEnd(Request $request, string $session, int $number)
    {
        $model = $this->ownedSession($request, $session)->load('roundTemplate.scoringProfile');
        $template = $model->roundTemplate;
        if ($number < 1 || $number > $template->ends) {
            throw ValidationException::withMessages(['number' => "Template ronde ini hanya punya {$template->ends} rambahan."]);
        }

        $data = $request->validate([
            'base_version' => ['present', 'nullable', 'integer', 'min:0'],
            // Room for the excess-arrow rule, but no unbounded payloads.
            'arrows' => ['present', 'array', 'max:'.($template->arrows_per_end * 2)],
            'arrows.*.id' => ['sometimes', 'uuid'],
            'arrows.*.idx' => ['required', 'integer', 'min:0'],
            'arrows.*.label' => ['required', 'string'],
            // A position is both coordinates or neither; the frame around the face ends near 1.1.
            'arrows.*.x' => ['nullable', 'numeric', 'between:-2,2', 'required_with:arrows.*.y'],
            'arrows.*.y' => ['nullable', 'numeric', 'between:-2,2', 'required_with:arrows.*.x'],
        ]);
        $base = $data['base_version'] ?? 0;
        $scorer = new EndScorer($template->scoringProfile->zones);

        return DB::transaction(function () use ($request, $model, $number, $data, $base, $scorer) {
            // Serialises writes to one session, so two requests cannot both create end $number.
            TrainingSession::whereKey($model->id)->lockForUpdate()->first();
            $end = $model->ends()->where('number', $number)->orderByDesc('version')->with('arrows')->first();

            if ($end && $this->alreadyApplied($end, $base, $data['arrows'], $scorer)) {
                return EndResource::make($end);
            }
            if ($end?->locked_at) {
                return $this->endConflict($end, 'Rambahan sudah dikunci dan tidak bisa diubah.');
            }
            if (($end?->version ?? 0) !== $base) {
                return $this->endConflict($end, 'Rambahan ini sudah diubah di tempat lain. Data terbaru dari server dipakai.');
            }

            $old = $end?->snapshot();
            $end ??= new End(['training_session_id' => $model->id, 'number' => $number]);
            $end->fill(['version' => $base + 1])->save();
            $this->replaceArrows($end, $scorer, $data['arrows'], 'arrows');
            ScoreAuditLog::record($end, $old === null ? 'created' : 'updated', $this->source($request), $old);

            return EndResource::make($end->load('arrows'))->response()->setStatusCode($old === null ? 201 : 200);
        });
    }

    /**
     * Deletes one end. Like writes, it needs the version being deleted (`?base_version=`), so an end
     * that changed elsewhere is not removed blindly. The row is soft-deleted and audit-logged; a
     * repeated request for an end that is already gone succeeds, so a client may retry.
     */
    public function deleteEnd(Request $request, string $session, int $number)
    {
        $model = $this->ownedSession($request, $session);
        $base = (int) $request->validate(['base_version' => ['required', 'integer', 'min:1']])['base_version'];

        return DB::transaction(function () use ($request, $model, $number, $base) {
            TrainingSession::whereKey($model->id)->lockForUpdate()->first();
            $end = $model->ends()->where('number', $number)->orderByDesc('version')->with('arrows')->first();

            if (! $end) {
                return response()->noContent();
            }
            if ($end->locked_at) {
                return $this->endConflict($end, 'Rambahan sudah dikunci dan tidak bisa dihapus.');
            }
            if ($end->version !== $base) {
                return $this->endConflict($end, 'Rambahan ini sudah diubah di tempat lain. Data terbaru dari server dipakai.');
            }

            ScoreAuditLog::record($end, 'deleted', $this->source($request), $end->snapshot());
            $end->delete();

            return response()->noContent();
        });
    }

    /** The same write arrived before: the stored end is exactly what this request would produce. */
    private function alreadyApplied(End $end, int $base, array $arrows, EndScorer $scorer): bool
    {
        if ($end->version !== $base + 1) {
            return false;
        }

        try {
            $labels = collect($arrows)->sortBy('idx')->map(fn ($a) => $scorer->zone($a['label'])['label'])->values()->all();
        } catch (InvalidArgumentException) {
            return false;
        }

        return $labels === $end->arrows->sortBy('idx')->pluck('label')->values()->all();
    }

    private function endConflict(?End $end, string $message)
    {
        return response()->json([
            'message' => $message,
            'server_version' => $end?->version ?? 0,
            'server_end' => $end ? EndResource::make($end->load('arrows')) : null,
        ], 409);
    }

    /** A live session of the logged in athlete; deleted sessions are a 404. */
    /**
     * The athlete's own session, or (AR-017) a session a coach or club admin may score: of a
     * current member of their club and linked to a pertemuan of that club.
     */
    private function ownedSession(Request $request, string $id): TrainingSession
    {
        $session = TrainingSession::with(['athlete:id,club_id', 'clubSession:id,club_id'])->findOrFail($id);
        $user = $request->user();
        if ($user->athlete && $session->athlete_id === $user->athlete->id) {
            return $session;
        }
        abort_unless(
            $this->isCoach($request)
                && $session->clubSession?->club_id === $user->club_id
                && $session->athlete?->club_id === $user->club_id,
            403, 'Training session belongs to another athlete.',
        );

        return $session;
    }

    /**
     * An athlete links training only to today's pertemuan, not to one already past. "Today" is the
     * athlete's: the server runs on UTC while clubs are on WIB to WIT, so the pertemuan must fall on
     * the training date the app sends, and that date must be within a day of the server's. Coaches
     * filling in a past pertemuan (AR-017) do not come through here.
     */
    private function ensureTodaysPertemuan(string $clubSessionId, string $date): void
    {
        $pertemuan = ClubSession::find($clubSessionId)?->date?->toDateString();
        $today = now()->startOfDay();
        $local = Carbon::parse($date)->startOfDay();
        if ($pertemuan !== $date || $local->lt($today->copy()->subDay()) || $local->gt($today->copy()->addDay())) {
            throw ValidationException::withMessages([
                'club_session_id' => 'Latihan hanya bisa ditautkan ke pertemuan hari ini.',
            ]);
        }
    }

    /**
     * A coach who trains themselves has no athlete row yet, so make one in their club on first use.
     * `gender` and `birth_year` are required columns the coach never gave us: placeholders, to be
     * corrected in the admin panel.
     */
    private function coachOwnProfile(User $user): Athlete
    {
        return Athlete::firstOrCreate(
            ['user_id' => $user->id],
            ['club_id' => $user->club_id, 'name' => $user->name, 'gender' => 'M', 'birth_year' => 1990],
        );
    }

    private function isCoach(Request $request): bool
    {
        $user = $request->user();

        return $user->hasRole('coach', 'club_admin') && $user->club_id !== null;
    }

    /** Audit source: a coach's write is told apart from the athlete's own. */
    private function source(Request $request): string
    {
        return $this->isCoach($request) ? 'coach' : 'api';
    }

    /** @deprecated Bulk offline sync for app builds before the online-first change; new clients use store/putEnd. */
    public function sync(Request $request)
    {
        $athlete = $this->athlete($request);
        $catalog = RoundTemplate::usableBy($request->user());

        $data = $request->validate([
            'sessions' => ['present', 'array', 'max:'.self::MAX_SESSIONS],
            'sessions.*.id' => ['required', 'uuid'],
            'sessions.*.round_template_code' => ['required', 'string', Rule::in((clone $catalog)->pluck('code'))],
            'sessions.*.club_session_id' => ['nullable', 'uuid', Rule::exists('club_sessions', 'id')->where('club_id', $athlete->club_id)],
            'sessions.*.date' => ['required', 'date_format:Y-m-d'],
            'sessions.*.note' => ['nullable', 'string'],
            'sessions.*.ends' => ['array'],
            'sessions.*.ends.*.id' => ['required', 'uuid'],
            'sessions.*.ends.*.number' => ['required', 'integer', 'min:1'],
            'sessions.*.ends.*.version' => ['required', 'integer', 'min:0'],
            'sessions.*.ends.*.locked_at' => ['nullable', 'date'],
            'sessions.*.ends.*.arrows' => ['array'],
            'sessions.*.ends.*.arrows.*.id' => ['required', 'uuid'],
            'sessions.*.ends.*.arrows.*.idx' => ['required', 'integer', 'min:0'],
            'sessions.*.ends.*.arrows.*.label' => ['required', 'string'],
            'sessions.*.ends.*.arrows.*.value' => ['sometimes', 'integer'],
            'sessions.*.ends.*.arrows.*.is_x' => ['sometimes', 'boolean'],
            'sessions.*.ends.*.arrows.*.x' => ['nullable', 'numeric'],
            'sessions.*.ends.*.arrows.*.y' => ['nullable', 'numeric'],
        ]);

        $ends = array_sum(array_map(fn ($s) => count($s['ends'] ?? []), $data['sessions']));
        if ($ends > self::MAX_ENDS) {
            throw ValidationException::withMessages([
                'sessions' => 'Maksimal '.self::MAX_ENDS.' rambahan per permintaan, dikirim '.$ends.'.',
            ]);
        }

        $templates = $catalog->with('scoringProfile')
            ->whereIn('code', array_column($data['sessions'], 'round_template_code'))
            ->get()->keyBy('code');

        $accepted = [];
        $conflicts = [];
        $deleted = [];

        DB::transaction(function () use ($data, $athlete, $templates, &$accepted, &$conflicts, &$deleted) {
            foreach ($data['sessions'] as $i => $s) {
                $session = TrainingSession::withTrashed()->find($s['id']);
                abort_if($session && $session->athlete_id != $athlete->id, 403, 'Training session belongs to another athlete.');

                // A session deleted on the server stays deleted; the device drops its copy.
                if ($session?->trashed()) {
                    $deleted[] = $session->id;

                    continue;
                }

                $template = $templates[$s['round_template_code']];
                $scorer = new EndScorer($template->scoringProfile->zones);

                $session ??= new TrainingSession(['id' => $s['id'], 'athlete_id' => $athlete->id]);
                $session->fill([
                    'round_template_id' => $template->id,
                    'club_session_id' => $s['club_session_id'] ?? null,
                    'date' => $s['date'],
                    'note' => $s['note'] ?? null,
                ])->save();

                foreach ($s['ends'] ?? [] as $j => $e) {
                    $end = End::withTrashed()->with('trainingSession:id,athlete_id')->find($e['id']);
                    abort_if($end && $end->trainingSession->athlete_id != $athlete->id, 403, 'End belongs to another athlete.');

                    // Deleted through the online API: an old app build must not bring it back.
                    if ($end?->trashed()) {
                        $conflicts[] = ['end_id' => $end->id, 'server_version' => $end->version, 'server_end' => null];

                        continue;
                    }

                    if ($end && ($end->locked_at || $e['version'] <= $end->version)) {
                        $conflicts[] = [
                            'end_id' => $end->id,
                            'server_version' => $end->version,
                            'server_end' => EndResource::make($end->load('arrows')),
                        ];

                        continue;
                    }

                    $old = $end?->snapshot();

                    $end ??= new End(['id' => $e['id']]);
                    $end->fill([
                        'training_session_id' => $session->id,
                        'number' => $e['number'],
                        'version' => $e['version'],
                        'locked_at' => isset($e['locked_at']) ? Carbon::parse($e['locked_at'])->utc() : null,
                    ])->save();

                    $this->replaceArrows($end, $scorer, $e['arrows'] ?? [], "sessions.$i.ends.$j.arrows");

                    // A device may bump the version without touching the arrows; logging that
                    // would only fill the audit trail with noise.
                    if ($old === null || $old['arrows'] !== $end->snapshot()['arrows']) {
                        ScoreAuditLog::record($end, $old === null ? 'created' : 'updated', 'sync', $old);
                    }

                    $accepted[] = $end->id;
                }
            }
        });

        return ['accepted_end_ids' => $accepted, 'conflicts' => $conflicts, 'deleted_session_ids' => $deleted];
    }

    public function resolve(Request $request, End $end)
    {
        $athlete = $this->athlete($request);
        $end->load('trainingSession.roundTemplate.scoringProfile');
        abort_unless($end->trainingSession->athlete_id === $athlete->id, 403, 'End belongs to another athlete.');

        $data = $request->validate([
            'strategy' => ['required', Rule::in(['keep_local', 'keep_server'])],
            'reason' => ['required_if:strategy,keep_local', 'nullable', 'string', 'max:500'],
            'arrows' => ['required_if:strategy,keep_local', 'missing_if:strategy,keep_server', 'array'],
            'arrows.*.id' => ['required', 'uuid'],
            'arrows.*.idx' => ['required', 'integer', 'min:0'],
            'arrows.*.label' => ['required', 'string'],
            'arrows.*.x' => ['nullable', 'numeric'],
            'arrows.*.y' => ['nullable', 'numeric'],
        ]);

        abort_if($end->locked_at !== null, 409, 'Rambahan sudah dikunci dan tidak bisa diubah.');

        DB::transaction(function () use ($data, $end) {
            $old = $end->snapshot();

            if ($data['strategy'] === 'keep_local') {
                $scorer = new EndScorer($end->trainingSession->roundTemplate->scoringProfile->zones);
                $end->fill(['version' => $end->version + 1])->save();
                $this->replaceArrows($end, $scorer, $data['arrows'], 'arrows');
            }

            ScoreAuditLog::record($end, 'conflict_resolved', 'api', $old, $data['reason'] ?? null);
        });

        return EndResource::make($end->load('arrows'));
    }

    /**
     * Checks every label against the profile first, so an unknown one comes back as a 422 on
     * `$errorKey.{index}.label` instead of a 500 halfway through the write.
     *
     * AR-046: when an arrow carries a position, the position decides the score. A label that
     * does not match it is rejected rather than stored, so x/y can be trusted for analysis.
     */
    private function replaceArrows(End $end, EndScorer $scorer, array $arrows, string $errorKey): void
    {
        foreach (array_values($arrows) as $k => $a) {
            try {
                $scorer->zone($a['label']);
            } catch (InvalidArgumentException $ex) {
                throw ValidationException::withMessages(["$errorKey.$k.label" => $ex->getMessage()]);
            }

            if (isset($a['x'], $a['y']) && $scorer->canPlot()) {
                $expected = $scorer->zoneAt((float) $a['x'], (float) $a['y'])['label'];
                if ($expected !== $a['label']) {
                    throw ValidationException::withMessages([
                        "$errorKey.$k.label" => "Nilai {$a['label']} tidak cocok dengan posisi panah (posisi itu bernilai $expected).",
                    ]);
                }
            }
        }

        $end->writeArrows($scorer, $arrows);
    }

    /** Soft delete, so other devices of the same athlete learn about it on their next pull. */
    public function destroy(Request $request, string $session)
    {
        $athlete = $this->athlete($request);
        $model = TrainingSession::withTrashed()->findOrFail($session);
        abort_unless($model->athlete_id == $athlete->id, 403, 'Training session belongs to another athlete.');

        // Deleting twice keeps the original tombstone timestamp, so a retry stays harmless.
        if (! $model->trashed()) {
            $model->delete();
        }

        return response()->noContent();
    }
}
