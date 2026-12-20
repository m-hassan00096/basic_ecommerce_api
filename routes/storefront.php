<?php

use App\Http\Controllers\ClientAddressController;
use App\Http\Controllers\SetDefaultAddressController;
use App\Http\Controllers\Storefront\Auth\ChangePasswordController;
use App\Http\Controllers\Storefront\Auth\ConfirmEmailChangeController;
use App\Http\Controllers\Storefront\Auth\ForgotPasswordController;
use App\Http\Controllers\Storefront\Auth\LoginController;
use App\Http\Controllers\Storefront\Auth\LogoutController;
use App\Http\Controllers\Storefront\Auth\ProfileController;
use App\Http\Controllers\Storefront\Auth\RegisterController;
use App\Http\Controllers\Storefront\Auth\ResendOtpController;
use App\Http\Controllers\Storefront\Auth\ResetPasswordController;
use App\Http\Controllers\Storefront\Auth\VerifyEmailController;
use App\Http\Controllers\Storefront\CategoryController;
use App\Http\Middleware\EnsureClientSession;
use Illuminate\Support\Facades\Route;

Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('categories/{slug}', [CategoryController::class, 'show'])->name('categories.show');

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('register', RegisterController::class)->middleware('throttle:client-code')->name('register');
    Route::post('forgot-password', ForgotPasswordController::class)->middleware('throttle:client-code')->name('forgot-password');
    Route::post('resend-otp', ResendOtpController::class)->middleware('throttle:client-code')->name('resend-otp');
    Route::post('verify-email', VerifyEmailController::class)->middleware('throttle:client-verify')->name('verify-email');
    Route::post('reset-password', ResetPasswordController::class)->middleware('throttle:client-verify')->name('reset-password');
    Route::post('login', LoginController::class)->middleware('throttle:client-login')->name('login');

    Route::middleware(EnsureClientSession::class)->group(function (): void {
        Route::get('me', [ProfileController::class, 'show'])->name('me.show');
        Route::put('me', [ProfileController::class, 'update'])->middleware('throttle:client-settings')->name('me.update');
        Route::post('verify-email-change', ConfirmEmailChangeController::class)->middleware('throttle:client-verify')->name('verify-email-change');
        Route::put('password', ChangePasswordController::class)->middleware('throttle:client-settings')->name('password');
        Route::post('logout', LogoutController::class)->name('logout');
    });
});

Route::middleware(EnsureClientSession::class)->group(function (): void {
    Route::apiResource('addresses', ClientAddressController::class)->only(['index', 'store', 'destroy']);
    Route::put('addresses/{address}', [ClientAddressController::class, 'update'])->name('addresses.update');
    Route::put('addresses/{address}/default', SetDefaultAddressController::class)->name('addresses.default');
});
