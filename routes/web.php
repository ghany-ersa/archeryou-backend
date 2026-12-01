<?php

use App\Http\Controllers\PasswordResetController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('/reset-password/{user}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password/{user}', [PasswordResetController::class, 'update']);
});
