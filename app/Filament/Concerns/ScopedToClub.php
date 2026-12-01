<?php

namespace App\Filament\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait ScopedToClub
{
    abstract protected static function scopeToClub(Builder $query, int $clubId): Builder;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return static::user()->isAdmin() ? $query : static::scopeToClub($query, static::user()->club_id);
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return static::ownsRecord($record) ? parent::getEditAuthorizationResponse($record) : Response::deny();
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::ownsRecord($record) ? parent::getDeleteAuthorizationResponse($record) : Response::deny();
    }

    public static function withForcedClub(array $data): array
    {
        if (! static::user()->isAdmin()) {
            $data['club_id'] = static::user()->club_id;
        }

        return $data;
    }

    protected static function ownsRecord(Model $record): bool
    {
        return static::user()->isAdmin() || $record->club_id === static::user()->club_id;
    }

    protected static function user(): User
    {
        return auth()->user();
    }
}
