<?php

namespace App\Http\Middleware;

use App\Actions\Admin\Auth\LogoutAction;
use App\Enums\HttpStatusCodeEnum;
use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

final class EnsureActiveStaff
{
    public function __construct(private readonly LogoutAction $logout) {}

    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user();
        abort_unless(
            $request->hasSession() && $staff instanceof User && $staff->currentAccessToken() instanceof TransientToken,
            HttpStatusCodeEnum::UNAUTHORIZED->value,
        );

        if ($staff->status !== UserStatus::Active || $staff->roles->count() !== 1) {
            $this->logout->execute($request->session());
            abort(HttpStatusCodeEnum::FORBIDDEN->value);
        }

        return $next($request);
    }
}
