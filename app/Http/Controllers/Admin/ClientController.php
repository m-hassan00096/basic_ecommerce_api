<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Clients\DeleteClientAction;
use App\Actions\Clients\ListClientsAction;
use App\Actions\Clients\SaveClientAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\IndexClientRequest;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Http\Resources\Clients\ClientListResource;
use App\Http\Resources\Clients\ClientResource;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class ClientController extends Controller
{
    public function index(IndexClientRequest $request, ListClientsAction $action): JsonResponse
    {
        return ApiResponse::success(ClientListResource::collection($action->execute($request->validated())));
    }

    public function show(Client $client): JsonResponse
    {
        return ApiResponse::success(new ClientResource($client));
    }

    public function store(StoreClientRequest $request, SaveClientAction $action): JsonResponse
    {
        $client = $action->execute($request->validated());

        return ApiResponse::success(new ClientResource($client), status: HttpStatusCodeEnum::CREATED);
    }

    public function update(UpdateClientRequest $request, Client $client, SaveClientAction $action): JsonResponse
    {
        $saved = $action->execute($request->validated(), $client);
        $pending = $saved->email !== $request->validated('email', $saved->email);

        return ApiResponse::success(new ClientResource($saved), $pending ? __('clients.email_pending') : null);
    }

    public function destroy(Client $client, DeleteClientAction $action): Response
    {
        $action->execute($client);

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
