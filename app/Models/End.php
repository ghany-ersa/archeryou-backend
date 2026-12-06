<?php

namespace App\Models;

use App\Support\Scoring\EndScorer;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class End extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = [];

    protected $touches = ['trainingSession'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'locked_at' => 'datetime'];
    }

    public function trainingSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class);
    }

    public function arrows(): HasMany
    {
        return $this->hasMany(Arrow::class)->orderBy('idx');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ScoreAuditLog::class);
    }

    /**
     * Replace every arrow. Each row needs a `label`; `id`, `idx`, `x` and `y` are optional.
     * `value` and `is_x` always come from the profile zone, never from the caller.
     */
    public function writeArrows(EndScorer $scorer, array $rows): void
    {
        $this->arrows()->delete();

        foreach (array_values($rows) as $i => $row) {
            $zone = $scorer->zone($row['label']);

            $this->arrows()->create([
                'id' => $row['id'] ?? (string) Str::uuid7(),
                'idx' => $row['idx'] ?? $i,
                'label' => $zone['label'],
                'value' => $zone['value'],
                'is_x' => $zone['is_x'],
                'x' => $row['x'] ?? null,
                'y' => $row['y'] ?? null,
            ]);
        }
    }

    /** The shape stored in `score_audit_logs.old_value` / `new_value`. */
    public function snapshot(): array
    {
        return [
            'version' => $this->version,
            'locked_at' => $this->locked_at?->toIso8601ZuluString(),
            'arrows' => $this->arrows()->get()->map->only('idx', 'label', 'value', 'is_x')->all(),
        ];
    }
}
