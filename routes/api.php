<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('health', HealthController::class)->name('health');
Route::prefix('admin')->name('admin.')->group(__DIR__.'/admin.php');
Route::prefix('storefront')->name('storefront.')->group(__DIR__.'/storefront.php');
