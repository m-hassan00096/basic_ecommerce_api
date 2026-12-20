<?php

namespace App\Exceptions;

use App\Enums\HttpStatusCodeEnum;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CategoryConflict extends HttpException
{
    /** @param array<string,int> $counts */
    public function __construct(string $message, public readonly array $counts = [])
    {
        parent::__construct(HttpStatusCodeEnum::CONFLICT->value, $message);
    }
}
