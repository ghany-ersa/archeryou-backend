<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * Only what the server cannot derive itself. Sessions started and ends recorded are read from
     * training_sessions/ends, so the app does not send them.
     *
     * - card_shared: {kind: end|session|video, format, action: save|share} (video = replay video, format story)
     * - outbox_sent: {delay_s} seconds between recording the end and the server accepting it
     * - outbox_rejected: {status, count?} HTTP status the server refused the end(s) with
     * - outbox_discarded: {count} ends still queued when the user logged out
     */
    public const NAMES = ['card_shared', 'outbox_sent', 'outbox_rejected', 'outbox_discarded', 'end_input'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['properties' => 'array', 'occurred_at' => 'datetime'];
    }
}
