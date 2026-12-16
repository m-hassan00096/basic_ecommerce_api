<?php

namespace App\Helpers;

use App\Enums\HttpStatusCodeEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

final class ApiResponse
{
    public static function success(
        mixed $data = null,
        ?string $message = null,
        HttpStatusCodeEnum $status = HttpStatusCodeEnum::OK,
    ): JsonResponse|Response {
        if ($status === HttpStatusCodeEnum::NO_CONTENT) {
            return response()->noContent();
        }

        $body = ['success' => true, 'message' => $message, 'data' => $data];

        if ($data instanceof ResourceCollection && $data->resource instanceof LengthAwarePaginator) {
            $page = $data->resource;
            $body['meta'] = [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ];
            $body['links'] = [
                'first' => $page->url(1),
                'last' => $page->url($page->lastPage()),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ];
        }

        return response()->json($body, $status->value);
    }

    public static function error(string $message, HttpStatusCodeEnum|int $status, array $errors = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => (object) $errors,
        ], $status instanceof HttpStatusCodeEnum ? $status->value : $status);
    }
}
