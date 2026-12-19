<?php

namespace App\Http\Controllers;

use App\Actions\Clients\DeleteAddressAction;
use App\Actions\Clients\SaveAddressAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Requests\Clients\AddressRequest;
use App\Http\Resources\Clients\ClientAddressResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class ClientAddressController extends Controller
{
    public function index(AddressRequest $request): JsonResponse
    {
        $addresses = $request->owner()->addresses()->orderByDesc('is_default')->oldest('id')->get();

        return ApiResponse::success(ClientAddressResource::collection($addresses));
    }

    public function store(AddressRequest $request, SaveAddressAction $action): JsonResponse
    {
        $address = $action->execute($request->owner(), $request->validated());

        return ApiResponse::success(new ClientAddressResource($address), status: HttpStatusCodeEnum::CREATED);
    }

    public function update(AddressRequest $request, SaveAddressAction $action): JsonResponse
    {
        $address = $action->execute($request->owner(), $request->validated(), $request->addressId());

        return ApiResponse::success(new ClientAddressResource($address));
    }

    public function destroy(AddressRequest $request, DeleteAddressAction $action): Response
    {
        $action->execute($request->owner(), $request->addressId());

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
