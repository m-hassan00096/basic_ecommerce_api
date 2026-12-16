<?php

use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\LogoutController;
use App\Http\Controllers\Admin\Auth\ProfileController;
use App\Http\Middleware\EnsureActiveStaff;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('login', LoginController::class)->middleware('throttle:staff-login')->name('login');

    Route::middleware(['auth:sanctum', EnsureActiveStaff::class])->group(function (): void {
        Route::get('me', ProfileController::class)->name('me');
        Route::post('logout', LogoutController::class)->name('logout');
    });
});
