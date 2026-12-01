<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubSessionAttendance extends Model
{
    public const STATUSES = ['present' => 'Hadir', 'absent' => 'Tidak hadir', 'excused' => 'Izin', 'late' => 'Terlambat'];

    protected $guarded = [];

    public function clubSession(): BelongsTo
    {
        return $this->belongsTo(ClubSession::class);
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }
}
