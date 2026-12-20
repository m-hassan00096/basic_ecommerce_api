<?php

use App\Http\Controllers\Admin\Auth\ChangePasswordController;
use App\Http\Controllers\Admin\Auth\ForgotPasswordController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\LogoutController;
use App\Http\Controllers\Admin\Auth\ProfileController;
use App\Http\Controllers\Admin\Auth\ResetPasswordController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\InviteClientController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SubcategoryController;
use App\Http\Controllers\Admin\UpdateClientStatusController;
use App\Http\Controllers\Admin\UpdateUserStatusController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ClientAddressController;
use App\Http\Controllers\SetDefaultAddressController;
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

    Route::apiResource('clients', ClientController::class)->only(['index', 'show', 'store', 'destroy'])
        ->middlewareFor(['index', 'show'], 'can:view_clients')
        ->middlewareFor('store', 'can:create_clients')
        ->middlewareFor('destroy', 'can:delete_clients');
    Route::put('clients/{client}', [ClientController::class, 'update'])->middleware('can:update_clients')->name('clients.update');
    Route::patch('clients/{client}/status', UpdateClientStatusController::class)
        ->middleware('can:change_client_status')->name('clients.status');
    Route::post('clients/{client}/activation', InviteClientController::class)
        ->middleware(['can:activate_client_accounts', 'throttle:client-code'])->name('clients.activation');

    Route::apiResource('clients.addresses', ClientAddressController::class)->only(['index', 'store', 'destroy'])
        ->middlewareFor('index', 'can:view_clients')
        ->middlewareFor(['store', 'destroy'], 'can:manage_client_addresses');
    Route::put('clients/{client}/addresses/{address}', [ClientAddressController::class, 'update'])
        ->middleware('can:manage_client_addresses')->name('clients.addresses.update');
    Route::put('clients/{client}/addresses/{address}/default', SetDefaultAddressController::class)
        ->middleware('can:manage_client_addresses')->name('clients.addresses.default');

    Route::scopeBindings()->group(function (): void {
        Route::apiResource('categories', CategoryController::class)->except('update')
            ->middlewareFor(['index', 'show'], 'can:view_categories')
            ->middlewareFor('store', 'can:create_categories')
            ->middlewareFor('destroy', 'can:delete_categories');
        Route::put('categories/{category}', [CategoryController::class, 'update'])
            ->middleware('can:update_categories')->name('categories.update');

        Route::apiResource('categories.subcategories', SubcategoryController::class)->except('update')
            ->middlewareFor(['index', 'show'], 'can:view_categories')
            ->middlewareFor('store', 'can:create_categories')
            ->middlewareFor('destroy', 'can:delete_categories');
        Route::put('categories/{category}/subcategories/{subcategory}', [SubcategoryController::class, 'update'])
            ->middleware('can:update_categories')->name('categories.subcategories.update');
    });
});
