<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per join request or membership period. `active` rows are mirrored in
 * `athletes.club_id`; ended ones keep the window during which the club could see training.
 */
class ClubMembership extends Model
{
    /** Requests nobody decided on within this many days count as expired. */
    public const PENDING_DAYS = 30;

    /** Statuses that were once a real membership, so they carry a `joined_at` window. */
    public const PERIODS = ['active', 'left', 'removed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
            'joined_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Waiting for a decision and not expired. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'pending')->where('requested_at', '>', now()->subDays(self::PENDING_DAYS));
    }

    /**
     * Where an athlete stands, for the app: `none`, `pending` (with the club asked) or `active`.
     * A request rejected in the last 30 days comes along so the app can say so.
     */
    public static function stateFor(Athlete $athlete): array
    {
        $club = fn (?Club $c) => $c ? $c->only('id', 'name', 'city') : null;
        $rows = $athlete->memberships()->with('club')->latest('id')->get();

        if ($athlete->club_id !== null) {
            $active = $rows->firstWhere('status', 'active');

            return ['status' => 'active', 'club' => $club($active?->club ?? $athlete->club), 'since' => $active?->joined_at?->toIso8601ZuluString()];
        }

        $expiry = now()->subDays(self::PENDING_DAYS);
        $pending = $rows->first(fn (self $m) => $m->status === 'pending' && $m->requested_at->greaterThan($expiry));
        $rejected = $rows->first(fn (self $m) => $m->status === 'rejected' && $m->decided_at?->greaterThan($expiry));
        $latestDecision = $rows->first(fn (self $m) => $m->status !== 'pending');

        return [
            'status' => $pending ? 'pending' : 'none',
            'club' => $club($pending?->club),
            'since' => $pending?->requested_at->toIso8601ZuluString(),
            'rejected' => ! $pending && $rejected && $rejected->is($latestDecision)
                ? ['club_name' => $rejected->club->name, 'note' => $rejected->note, 'at' => $rejected->decided_at->toIso8601ZuluString()]
                : null,
        ];
    }
}
