<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ScopedToUserClub;
use App\Http\Controllers\Controller;
use App\Http\Resources\TrainingSessionResource;
use App\Models\AgeClass;
use App\Models\Athlete;
use App\Models\End;
use App\Models\ScoreAuditLog;
use App\Models\TrainingSession;
use App\Support\Clubs\ClubDashboard;
use App\Support\Scoring\ProgressStats;
use Illuminate\Http\Request;

class ClubController extends Controller
{
    use ScopedToUserClub;

    /** How many audit rows one athlete request returns. */
    private const AUDIT_LOG_LIMIT = 100;

    public function athletes(Request $request)
    {
        $ageClasses = AgeClass::orderBy('sort_order')->get();
        $clubId = $this->clubId($request);
        $visible = fn ($q) => $q->visibleToClub($clubId);

        return ['data' => Athlete::where('club_id', $clubId)
            ->with('divisionRef:id,code')
            ->withCount(['trainingSessions as sessions_count' => $visible])
            ->withMax(['trainingSessions as last_session_date' => $visible], 'date')
            ->withCasts(['last_session_date' => 'date'])
            ->orderBy('name')
            ->get()
            ->map(fn (Athlete $a) => [
                ...$a->only('id', 'name', 'gender', 'birth_year', 'division', 'sessions_count'),
                'division_code' => $a->divisionRef?->code,
                'age' => $a->age(),
                'age_class_code' => AgeClass::forAge($a->age(), $ageClasses)?->code,
                'last_session_date' => $a->last_session_date?->toDateString(),
            ])];
    }

    /**
     * Training of the club as CSV for Excel (AR-020): one row per session, or per arrow with
     * `detail=arrows`. Semicolons and decimal commas with a UTF-8 BOM, which is what Excel in an
     * Indonesian locale opens without an import dialog. Only training the club may see.
     */
    public function export(Request $request)
    {
        $clubId = $this->clubId($request);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'detail' => ['nullable', 'in:sessions,arrows'],
        ]);
        $to = $data['to'] ?? today()->toDateString();
        $from = $data['from'] ?? today()->subDays(89)->toDateString();
        $perArrow = ($data['detail'] ?? 'sessions') === 'arrows';

        $sessions = TrainingSession::visibleToClub($clubId)
            ->whereBetween('date', [$from, $to])
            ->with(['athlete:id,name', 'roundTemplate.scoringProfile:id,zones', 'clubSession:id,date,title', 'ends.arrows'])
            ->orderBy('date')->orderBy('id')->get();

        $decimal = fn (?float $v) => $v === null ? '' : str_replace('.', ',', (string) round($v, 2));
        $rows = [$perArrow
            ? ['Tanggal', 'Atlet', 'Template', 'Jarak (m)', 'Rambahan', 'Panah ke', 'Label', 'Nilai', 'X', 'Posisi x', 'Posisi y']
            : ['Tanggal', 'Atlet', 'Template', 'Jarak (m)', 'Rambahan', 'Panah', 'Total', 'X', '10+X', 'Miss', 'Rata-rata/panah', 'Pertemuan']];
        foreach ($sessions as $s) {
            $t = $s->roundTemplate;
            if ($perArrow) {
                foreach ($s->ends as $end) {
                    foreach ($end->arrows as $a) {
                        $rows[] = [$s->date->toDateString(), $s->athlete->name, $t->name, $t->distance_m, $end->number,
                            $a->idx + 1, $a->label, $a->value, $a->is_x ? 1 : 0, $decimal($a->x), $decimal($a->y)];
                    }
                }

                continue;
            }
            $stats = ProgressStats::forSession($s);
            if ($stats['arrows'] === 0) {
                continue;
            }
            $rows[] = [$s->date->toDateString(), $s->athlete->name, $t->name, $t->distance_m, count($s->ends),
                $stats['arrows'], $stats['total'], $stats['x'], $stats['tens'], $stats['misses'],
                $decimal($stats['avg_per_arrow']),
                $s->clubSession ? trim($s->clubSession->date->toDateString().' '.$s->clubSession->title) : ''];
        }

        $csv = fopen('php://temp', 'r+');
        fwrite($csv, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($csv, $row, ';', '"', '');
        }
        rewind($csv);
        $body = stream_get_contents($csv);
        fclose($csv);
        $name = "latihan-klub-{$from}-{$to}".($perArrow ? '-panah' : '').'.csv';

        return response($body, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
        ]);
    }

    /** The coach's overview (AR-016). */
    public function dashboard(Request $request)
    {
        return ['data' => ClubDashboard::for($this->clubId($request))];
    }

    public function trainingSessions(Request $request, Athlete $athlete)
    {
        return TrainingSessionResource::collection(
            $this->clubAthlete($request, $athlete)->trainingSessions()->visibleToClub($this->clubId($request))
                ->with(TrainingSessionResource::WITH)->orderBy('date')->orderBy('created_at')->get()
        );
    }

    public function auditLogs(Request $request, Athlete $athlete)
    {
        $this->clubAthlete($request, $athlete);

        // Including deleted ends: their `deleted` rows are part of the history.
        $sessions = $athlete->trainingSessions()->visibleToClub($this->clubId($request))->select('training_sessions.id');
        $ends = End::withTrashed()->whereIn('training_session_id', $sessions)->select('id');

        return ['data' => ScoreAuditLog::whereIn('end_id', $ends)
            ->with('user:id,name')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::AUDIT_LOG_LIMIT)
            ->get()
            ->map(fn (ScoreAuditLog $log) => [
                ...$log->only('end_id', 'action', 'source', 'reason', 'old_value', 'new_value'),
                'user_name' => $log->user?->name,
                'created_at' => $log->created_at->toIso8601ZuluString(),
            ])];
    }

    /**
     * Progress figures for one athlete, so the coach view does not have to download every arrow
     * of every session to draw a chart.
     */
    public function stats(Request $request, Athlete $athlete)
    {
        $sessions = $this->clubAthlete($request, $athlete)->trainingSessions()->visibleToClub($this->clubId($request))
            ->with(['roundTemplate.scoringProfile:id,zones', 'ends.arrows:id,end_id,label,value,is_x'])
            ->get();

        return ['data' => ProgressStats::byTemplate($sessions)];
    }
}
