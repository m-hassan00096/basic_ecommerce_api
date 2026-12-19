<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Clients\SetClientStatusAction;
use App\Enums\ClientStatus;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\UpdateClientStatusRequest;
use App\Http\Resources\Clients\ClientResource;
use App\Models\Client;
use Illuminate\Http\JsonResponse;

final class UpdateClientStatusController extends Controller
{
    public function __invoke(UpdateClientStatusRequest $request, Client $client, SetClientStatusAction $action): JsonResponse
    {
        $updated = $action->execute($client, ClientStatus::from((int) $request->validated('status')));

        return ApiResponse::success(new ClientResource($updated));
    }
}
