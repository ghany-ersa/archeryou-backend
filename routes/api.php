<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ClubController;
use App\Http\Controllers\Api\ClubMembershipController;
use App\Http\Controllers\Api\ClubSessionController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\LeaderboardController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\MyClubController;
use App\Http\Controllers\Api\MyRoundTemplateController;
use App\Http\Controllers\Api\TrainingSessionController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::delete('/me', [AuthController::class, 'destroy'])->middleware('throttle:login');
    Route::get('/scoring-profiles', [CatalogController::class, 'scoringProfiles']);
    Route::get('/round-templates', [CatalogController::class, 'roundTemplates']);
    Route::get('/master-data', MasterDataController::class);
    // Bulk offline sync, kept for app builds from before the online-first change.
    Route::post('/sync/training-sessions', [TrainingSessionController::class, 'sync'])->middleware('throttle:sync');
    Route::post('/sync/ends/{end}/resolve', [TrainingSessionController::class, 'resolve']);
    Route::get('/training-sessions', [TrainingSessionController::class, 'index']);
    Route::post('/training-sessions', [TrainingSessionController::class, 'store'])->middleware('throttle:writes');
    Route::get('/training-sessions/{session}', [TrainingSessionController::class, 'show'])->whereUuid('session');
    Route::put('/training-sessions/{session}/ends/{number}', [TrainingSessionController::class, 'putEnd'])
        ->whereUuid('session')->whereNumber('number')->middleware('throttle:writes');
    Route::delete('/training-sessions/{session}/ends/{number}', [TrainingSessionController::class, 'deleteEnd'])
        ->whereUuid('session')->whereNumber('number')->middleware('throttle:writes');
    Route::delete('/training-sessions/{session}', [TrainingSessionController::class, 'destroy']);
    Route::post('/events', EventController::class)->middleware('throttle:events');
    Route::get('/my/club-sessions', [ClubSessionController::class, 'mine']);
    Route::get('/club/dashboard', [ClubController::class, 'dashboard']);
    Route::get('/club/export', [ClubController::class, 'export'])->middleware('throttle:writes');
    Route::get('/club/athletes', [ClubController::class, 'athletes']);
    Route::get('/club/athletes/{athlete}/training-sessions', [ClubController::class, 'trainingSessions']);
    Route::get('/club/athletes/{athlete}/audit-logs', [ClubController::class, 'auditLogs']);
    Route::get('/club/athletes/{athlete}/stats', [ClubController::class, 'stats']);
    // Joining a club (AR-026, AR-049). Codes are short, so looking one up is rate limited.
    // Personal training plans (AR-042).
    Route::get('/my/round-templates', [MyRoundTemplateController::class, 'index']);
    Route::post('/my/round-templates', [MyRoundTemplateController::class, 'store'])->middleware('throttle:templates');
    Route::post('/my/round-templates/{code}/duplicate', [MyRoundTemplateController::class, 'duplicate'])->middleware('throttle:templates');
    Route::patch('/my/round-templates/{code}', [MyRoundTemplateController::class, 'update'])->middleware('throttle:templates');
    Route::delete('/my/round-templates/{code}', [MyRoundTemplateController::class, 'destroy'])->middleware('throttle:writes');
    Route::get('/my/club', [MyClubController::class, 'show']);
    Route::get('/clubs/by-code/{code}', [MyClubController::class, 'lookup'])->middleware('throttle:club-code');
    Route::post('/my/club-requests', [MyClubController::class, 'requestJoin'])->middleware('throttle:club-code');
    Route::delete('/my/club-requests/current', [MyClubController::class, 'cancel'])->middleware('throttle:writes');
    Route::post('/my/club/leave', [MyClubController::class, 'leave'])->middleware('throttle:writes');
    Route::get('/club/requests', [ClubMembershipController::class, 'requests']);
    Route::post('/club/requests/{membership}/approve', [ClubMembershipController::class, 'approve'])->middleware('throttle:writes');
    Route::post('/club/requests/{membership}/reject', [ClubMembershipController::class, 'reject'])->middleware('throttle:writes');
    Route::post('/club/athletes/{athlete}/remove', [ClubMembershipController::class, 'remove'])->middleware('throttle:writes');
    Route::get('/club/join-code', [ClubMembershipController::class, 'joinCode']);
    Route::post('/club/join-code/rotate', [ClubMembershipController::class, 'rotateJoinCode'])->middleware('throttle:writes');
    Route::patch('/club/join-code', [ClubMembershipController::class, 'updateJoinCode'])->middleware('throttle:writes');
    // Pertemuan leaderboard (AR-068).
    Route::get('/club-sessions/{clubSession}/leaderboard', [LeaderboardController::class, 'show']);
    Route::post('/club/sessions/{clubSession}/leaderboard/hidden', [LeaderboardController::class, 'hide'])->middleware('throttle:writes');
    Route::patch('/my/leaderboard', [LeaderboardController::class, 'preference'])->middleware('throttle:writes');
    Route::get('/club/sessions', [ClubSessionController::class, 'index']);
    Route::post('/club/sessions', [ClubSessionController::class, 'store']);
    Route::get('/club/sessions/{clubSession}', [ClubSessionController::class, 'show']);
    Route::patch('/club/sessions/{clubSession}', [ClubSessionController::class, 'update']);
    Route::delete('/club/sessions/{clubSession}', [ClubSessionController::class, 'destroy']);
    Route::put('/club/sessions/{clubSession}/attendance', [ClubSessionController::class, 'attendance']);
});
