<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScoreAuditLog extends Model
{
    public const ACTIONS = [
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'conflict_resolved' => 'Konflik diselesaikan',
        'admin_edit' => 'Diedit admin',
        'deleted' => 'Dihapus',
    ];

    public const SOURCES = ['sync' => 'Sync', 'admin' => 'Panel admin', 'api' => 'API', 'coach' => 'Pelatih'];

    /** Log rows are append-only, so there is nothing for `updated_at` to record. */
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['old_value' => 'array', 'new_value' => 'array'];
    }

    /**
     * Append one row for a change to an end. `$old` is the snapshot taken before the change
     * (null when the end was just created); the new value is read back from the end itself.
     */
    public static function record(End $end, string $action, string $source, ?array $old = null, ?string $reason = null): self
    {
        return static::create([
            'end_id' => $end->id,
            'user_id' => auth()->id(),
            'action' => $action,
            'source' => $source,
            'old_value' => $old,
            // A deleted end has no new value; its last state is in old_value.
            'new_value' => $action === 'deleted' ? null : $end->snapshot(),
            'reason' => $reason,
        ]);
    }

    /** Arrow labels of one snapshot column, in input order — "X, 9, M". */
    public function arrowLabels(string $column): string
    {
        return collect($this->{$column}['arrows'] ?? [])->pluck('label')->implode(', ') ?: '–';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function end(): BelongsTo
    {
        // Deleted ends stay reachable, so their audit rows keep showing in the panel and coach view.
        return $this->belongsTo(End::class)->withTrashed();
    }
}
