<?php

namespace App\Providers;

use App\Models\Category;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::bind('category', fn (string $id): Category => Category::roots()->findOrFail($id));

        RateLimiter::for('client-login', fn (Request $request): array => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('login:'.$this->emailKey($request).'|'.$request->ip()),
        ]);

        RateLimiter::for('client-code', fn (Request $request): array => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perHour(6)->by('hour:'.$this->emailKey($request)),
        ]);

        RateLimiter::for('client-verify', fn (Request $request): array => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinutes(15, 10)->by('email:'.$this->emailKey($request)),
        ]);

        RateLimiter::for('client-settings', fn (Request $request): Limit => Limit::perMinute(5)->by('client:'.$request->user()->getAuthIdentifier())
        );

        RateLimiter::for('staff-login', fn (Request $request): array => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('login:'.$this->emailKey($request).'|'.$request->ip()),
        ]);

        RateLimiter::for('staff-password', fn (Request $request): array => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('staff:'.$request->user()->getAuthIdentifier()),
        ]);

        RateLimiter::for('staff-forgot', fn (Request $request): array => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perHour(6)->by('hour:'.$this->emailKey($request)),
            Limit::perMinute(1)->by('minute:'.$this->emailKey($request)),
        ]);

        RateLimiter::for('staff-reset', fn (Request $request): array => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinutes(15, 10)->by('email:'.$this->emailKey($request)),
        ]);
    }

    private function emailKey(Request $request): string
    {
        $email = $request->input('email');

        return hash('sha256', is_string($email) ? Str::lower(trim($email)) : '');
    }
}
