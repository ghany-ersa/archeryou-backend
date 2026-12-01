<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Phone;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'phone', 'password', 'role', 'club_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['admin' => 'Admin', 'club_admin' => 'Admin klub', 'coach' => 'Pelatih', 'athlete' => 'Atlet'];

    protected $attributes = ['role' => 'athlete'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Stored canonically however it was typed; an unrecognised value is kept for validation to refuse. */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => filled($value) ? (Phone::normalize($value) ?? $value) : null);
    }

    public function athlete(): HasOne
    {
        return $this->hasOne(Athlete::class);
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function catalogClubId(): ?int
    {
        return $this->club_id ?? $this->athlete?->club_id;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() || ($this->hasRole('club_admin') && $this->club_id !== null);
    }
}
