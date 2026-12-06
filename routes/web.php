<?php

use App\Http\Controllers\PasswordResetController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Play Store requires a public page explaining deletion (AR-025).
Route::get('/privacy', fn () => view('privacy', [
    'updated' => '7 Desember 2026',
    'contact' => config('app.privacy_contact') ?: 'admin klubmu atau pengelola aplikasi ARCHERYOU',
]))->name('privacy');

Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('/reset-password/{user}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password/{user}', [PasswordResetController::class, 'update']);
});
