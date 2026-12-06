<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Club extends Model
{
    /** No 0/O, 1/I/L: the code is read aloud and typed from a chat message. */
    public const JOIN_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const JOIN_CODE_LENGTH = 6;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $club) {
            $club->join_code ??= self::newJoinCode();
        });
    }

    protected function casts(): array
    {
        return ['join_open' => 'boolean'];
    }

    public static function newJoinCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::JOIN_CODE_LENGTH; $i++) {
                $code .= self::JOIN_CODE_ALPHABET[random_int(0, strlen(self::JOIN_CODE_ALPHABET) - 1)];
            }
        } while (static::where('join_code', $code)->exists());

        return $code;
    }

    /** Upper case, spaces and dashes removed: "abc 7k2" and "ABC-7K2" both work. */
    public static function normalizeJoinCode(?string $code): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', (string) $code));
    }

    /** Public URL of the logo for share cards (AR-019), or null. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ClubMembership::class);
    }
}
