<?php

namespace App\Services\Admin\Users;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class StaffAvatar
{
    public function store(UploadedFile $file): string
    {
        $path = $file->store('avatars', 'public');

        if ($path === false) {
            throw new RuntimeException('Staff avatar storage failed.');
        }

        return $path;
    }

    public function discard(?string $path): void
    {
        if (! $path) {
            return;
        }

        try {
            if (! Storage::disk('public')->delete($path)) {
                Log::warning('Staff avatar cleanup failed.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
