<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoundTemplate;
use App\Models\TargetFace;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An athlete's own training plans (AR-042): personal round templates, visible to their owner
 * only, never verified, locked once a session used them, archived rather than deleted.
 */
class MyRoundTemplateController extends Controller
{
    public const MAX_ACTIVE = 50;

    /** Every plan of the user, archived ones too: the app needs them to show old sessions. */
    public function index(Request $request)
    {
        return ['data' => RoundTemplate::where('user_id', $request->user()->id)
            ->with(['scoringProfile:id,code', 'targetFace:id,code,name'])
            ->withCount(['trainingSessions' => fn ($q) => $q->withTrashed()])
            ->orderByDesc('id')->get()
            ->map(fn (RoundTemplate $t) => self::present($t))];
    }

    public function store(Request $request)
    {
        $this->ensureRoom($request);
        $template = RoundTemplate::create([
            ...$this->attributes($request),
            'code' => 'my-'.Str::lower(Str::random(8)),
            'user_id' => $request->user()->id,
            'club_id' => null,
            'verified' => false,
            'end_time_limit_s' => null,
        ]);

        return response()->json(['data' => self::present($template->loadCount('trainingSessions'))], 201);
    }

    public function update(Request $request, string $code)
    {
        $template = $this->own($request, $code);
        abort_if($this->used($template), 409, 'Rencana ini sudah dipakai latihan. Duplikat untuk mengubahnya.');
        abort_if($template->archived_at !== null, 409, 'Rencana ini sudah diarsipkan.');

        $template->update($this->attributes($request));

        return ['data' => self::present($template->loadCount('trainingSessions'))];
    }

    public function duplicate(Request $request, string $code)
    {
        $source = $this->own($request, $code);
        $this->ensureRoom($request);

        $copy = $source->replicate(['archived_at']);
        $copy->fill(['code' => 'my-'.Str::lower(Str::random(8)), 'name' => Str::limit("{$source->name} (salinan)", 60, '')])->save();

        return response()->json(['data' => self::present($copy->loadCount('trainingSessions'))], 201);
    }

    /** Archive: gone from the plan list, past sessions still read the template. */
    public function destroy(Request $request, string $code)
    {
        $template = $this->own($request, $code);
        $template->archived_at ??= now();
        $template->save();

        return response()->noContent();
    }

    public static function present(RoundTemplate $t): array
    {
        $t->loadMissing(['scoringProfile:id,code', 'targetFace:id,code,name']);

        return [
            'code' => $t->code,
            'name' => $t->name,
            'scoring_profile_code' => $t->scoringProfile->code,
            'face_cm' => $t->face_cm,
            'target_face_code' => $t->targetFace?->code,
            'distance_m' => $t->distance_m,
            'arrows_per_end' => $t->arrows_per_end,
            'ends' => $t->ends,
            'end_time_limit_s' => null,
            'verified' => false,
            'owner' => 'me',
            'archived' => $t->archived_at !== null,
            'sessions_count' => (int) ($t->training_sessions_count ?? 0),
        ];
    }

    /** 404 for someone else's plan: whether it exists is none of their business. */
    private function own(Request $request, string $code): RoundTemplate
    {
        return RoundTemplate::where('user_id', $request->user()->id)->where('code', $code)->firstOrFail();
    }

    private function used(RoundTemplate $template): bool
    {
        return $template->trainingSessions()->withTrashed()->exists();
    }

    private function ensureRoom(Request $request): void
    {
        $active = RoundTemplate::where('user_id', $request->user()->id)->whereNull('archived_at')->count();
        abort_if($active >= self::MAX_ACTIVE, 422, 'Maksimal '.self::MAX_ACTIVE.' rencana aktif. Arsipkan yang tidak dipakai.');
    }

    private function attributes(Request $request): array
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'distance_m' => ['required', 'integer', 'between:1,90'],
            'ends' => ['required', 'integer', 'between:1,36'],
            'arrows_per_end' => ['required', 'integer', 'between:1,12'],
            'target_face_code' => ['required', 'string'],
        ], [
            'distance_m.between' => 'Jarak 1–90 m.',
            'ends.between' => 'Rambahan 1–36.',
            'arrows_per_end.between' => 'Panah per rambahan 1–12.',
        ]);

        $face = TargetFace::where('code', $data['target_face_code'])->whereNotNull('scoring_profile_id')->first()
            ?? throw ValidationException::withMessages(['target_face_code' => 'Target face ini belum bisa dipakai untuk rencana latihan.']);

        $name = trim((string) ($data['name'] ?? ''));

        return [
            'name' => $name !== '' ? $name : "{$data['distance_m']} m · {$data['ends']}×{$data['arrows_per_end']} · {$face->name}",
            'distance_m' => $data['distance_m'],
            'ends' => $data['ends'],
            'arrows_per_end' => $data['arrows_per_end'],
            'target_face_id' => $face->id,
            'face_cm' => $face->size_cm,
            'scoring_profile_id' => $face->scoring_profile_id,
        ];
    }
}
