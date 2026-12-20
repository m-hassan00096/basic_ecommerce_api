<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Clients\ClientSessions;
use Illuminate\Http\Response;

final class LogoutController extends Controller
{
    public function __invoke(ClientSessions $sessions): Response
    {
        $sessions->logout();

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
