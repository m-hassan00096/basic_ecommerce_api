<?php

namespace App\Http\Controllers;

use App\Actions\Clients\SaveAddressAction;
use App\Helpers\ApiResponse;
use App\Http\Requests\Clients\AddressRequest;
use App\Http\Resources\Clients\ClientAddressResource;
use Illuminate\Http\JsonResponse;

final class SetDefaultAddressController extends Controller
{
    public function __invoke(AddressRequest $request, SaveAddressAction $action): JsonResponse
    {
        $address = $action->execute($request->owner(), ['isDefault' => true], $request->addressId());

        return ApiResponse::success(new ClientAddressResource($address));
    }
}
