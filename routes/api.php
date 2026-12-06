<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ClubController;
use App\Http\Controllers\Api\ClubSessionController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\TrainingSessionController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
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
    Route::get('/club/athletes', [ClubController::class, 'athletes']);
    Route::get('/club/athletes/{athlete}/training-sessions', [ClubController::class, 'trainingSessions']);
    Route::get('/club/athletes/{athlete}/audit-logs', [ClubController::class, 'auditLogs']);
    Route::get('/club/athletes/{athlete}/stats', [ClubController::class, 'stats']);
    Route::get('/club/sessions', [ClubSessionController::class, 'index']);
    Route::post('/club/sessions', [ClubSessionController::class, 'store']);
    Route::get('/club/sessions/{clubSession}', [ClubSessionController::class, 'show']);
    Route::patch('/club/sessions/{clubSession}', [ClubSessionController::class, 'update']);
    Route::delete('/club/sessions/{clubSession}', [ClubSessionController::class, 'destroy']);
    Route::put('/club/sessions/{clubSession}/attendance', [ClubSessionController::class, 'attendance']);
});
