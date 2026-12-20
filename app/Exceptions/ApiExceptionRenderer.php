<?php

namespace App\Exceptions;

use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ApiExceptionRenderer
{
    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        if (! $request->is('api', 'api/*')) {
            return $response;
        }

        $code = $response->getStatusCode();
        $message = trans()->has("api.errors.$code") ? __("api.errors.$code") : __('api.errors.default');
        $errors = $exception instanceof ValidationException ? $exception->errors() : [];
        if ($exception instanceof CategoryConflict) {
            $message = $exception->getMessage();
            $errors = $exception->counts;
        }

        $result = ApiResponse::error($message, HttpStatusCodeEnum::tryFrom($code) ?? $code, $errors);

        foreach (['Allow', 'Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'WWW-Authenticate'] as $header) {
            if ($response->headers->has($header)) {
                $result->headers->set($header, $response->headers->get($header));
            }
        }

        return $result;
    }
}
