<?php

return [
    'healthy' => 'The API is available.',
    'errors' => [
        400 => 'The request is invalid.',
        401 => 'Authentication is required.',
        403 => 'Access denied.',
        404 => 'Resource not found.',
        405 => 'This HTTP method is not supported.',
        409 => 'The request conflicts with the current state.',
        413 => 'The uploaded content is too large.',
        419 => 'The session has expired. Please refresh and try again.',
        422 => 'Please check the submitted fields.',
        429 => 'Too many requests. Please try again later.',
        500 => 'An unexpected error occurred.',
        503 => 'The service is temporarily unavailable.',
        'default' => 'The request could not be completed.',
    ],
];
