<?php

use App\Http\Controllers\Admin\Auth\ChangePasswordController;
use App\Http\Controllers\Admin\Auth\ForgotPasswordController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\LogoutController;
use App\Http\Controllers\Admin\Auth\ProfileController;
use App\Http\Controllers\Admin\Auth\ResetPasswordController;
use App\Http\Middleware\EnsureActiveStaff;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('login', LoginController::class)->middleware('throttle:staff-login')->name('login');

    Route::post('forgot-password', ForgotPasswordController::class)->middleware('throttle:staff-forgot')->name('forgot-password');
    Route::post('reset-password', ResetPasswordController::class)->middleware('throttle:staff-reset')->name('reset-password');

    Route::middleware(['auth:sanctum', EnsureActiveStaff::class])->group(function (): void {
        Route::get('me', ProfileController::class)->name('me');
        Route::put('password', ChangePasswordController::class)->middleware('throttle:staff-password')->name('password');
        Route::post('logout', LogoutController::class)->name('logout');
    });
});
