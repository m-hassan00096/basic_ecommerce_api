<?php

use App\Http\Controllers\Admin\Auth\ChangePasswordController;
use App\Http\Controllers\Admin\Auth\ForgotPasswordController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\LogoutController;
use App\Http\Controllers\Admin\Auth\ProfileController;
use App\Http\Controllers\Admin\Auth\ResetPasswordController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UpdateUserStatusController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\EnsureActiveStaff;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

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

Route::middleware(['auth:sanctum', EnsureActiveStaff::class])->group(function (): void {
    Route::get('roles', [RoleController::class, 'index'])
        ->middleware(PermissionMiddleware::using('view_users|create_users|update_users'))
        ->name('roles.index');

    Route::apiResource('users', UserController::class)->only(['index', 'show', 'store'])
        ->middlewareFor(['index', 'show'], 'can:view_users')
        ->middlewareFor('store', ['can:create_users', 'can:assign_user_roles']);

    Route::put('users/{user}', [UserController::class, 'update'])->middleware('can:update_users')->name('users.update');
    Route::patch('users/{user}/status', UpdateUserStatusController::class)
        ->middleware('can:change_user_status')->name('users.status');
});
