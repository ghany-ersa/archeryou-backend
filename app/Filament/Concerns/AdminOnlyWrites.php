<?php

namespace App\Filament\Concerns;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Global master data: every panel user may look, only `admin` may change. There is no
 * `club_id` to scope by, so club admins get a read-only view of the same rows.
 */
trait AdminOnlyWrites
{
    public static function getCreateAuthorizationResponse(): Response
    {
        return auth()->user()->isAdmin() ? parent::getCreateAuthorizationResponse() : Response::deny();
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return auth()->user()->isAdmin() ? parent::getEditAuthorizationResponse($record) : Response::deny();
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return auth()->user()->isAdmin() ? parent::getDeleteAuthorizationResponse($record) : Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return auth()->user()->isAdmin() ? parent::getDeleteAnyAuthorizationResponse() : Response::deny();
    }
}
