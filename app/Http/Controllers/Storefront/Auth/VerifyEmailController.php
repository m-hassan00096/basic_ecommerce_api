<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\CompleteRegistrationAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\VerifyEmailRequest;
use Illuminate\Http\Response;

final class VerifyEmailController extends Controller
{
    public function __invoke(VerifyEmailRequest $request, CompleteRegistrationAction $action): Response
    {
        $action->execute($request->validated());

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
