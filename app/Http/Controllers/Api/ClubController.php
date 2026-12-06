<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ScopedToUserClub;
use App\Http\Controllers\Controller;
use App\Http\Resources\TrainingSessionResource;
use App\Models\AgeClass;
use App\Models\Athlete;
use App\Models\End;
use App\Models\ScoreAuditLog;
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

        return ['data' => Athlete::where('club_id', $this->clubId($request))
            ->with('divisionRef:id,code')
            ->withCount('trainingSessions as sessions_count')
            ->withMax('trainingSessions as last_session_date', 'date')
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

    public function trainingSessions(Request $request, Athlete $athlete)
    {
        return TrainingSessionResource::collection(
            $this->clubAthlete($request, $athlete)->trainingSessions()
                ->with(TrainingSessionResource::WITH)->orderBy('date')->orderBy('created_at')->get()
        );
    }

    public function auditLogs(Request $request, Athlete $athlete)
    {
        $this->clubAthlete($request, $athlete);

        // Including deleted ends: their `deleted` rows are part of the history.
        $ends = End::withTrashed()->whereIn('training_session_id', $athlete->trainingSessions()->select('id'))->select('id');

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
        $sessions = $this->clubAthlete($request, $athlete)->trainingSessions()
            ->with(['roundTemplate.scoringProfile:id,zones', 'ends.arrows:id,end_id,label,value,is_x'])
            ->get();

        return ['data' => ProgressStats::byTemplate($sessions)];
    }
}
