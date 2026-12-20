<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::pattern('category', '[1-9][0-9]*');
Route::pattern('subcategory', '[1-9][0-9]*');
Route::pattern('client', '[1-9][0-9]*');
Route::pattern('address', '[1-9][0-9]*');

Route::get('health', HealthController::class)->name('health');
Route::prefix('admin')->name('admin.')->group(__DIR__.'/admin.php');
Route::prefix('storefront')->name('storefront.')->group(__DIR__.'/storefront.php');
