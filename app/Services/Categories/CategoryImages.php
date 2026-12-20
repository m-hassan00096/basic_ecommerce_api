<?php

namespace App\Services\Categories;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class CategoryImages
{
    /** @param list<string> $uploads */
    public function store(UploadedFile $file, array &$uploads): string
    {
        $path = $file->store('categories', 'public');
        if ($path === false) {
            throw new RuntimeException('Category image storage failed.');
        }
        $uploads[] = $path;

        return $path;
    }

    public function discard(string $path): void
    {
        try {
            if (! Storage::disk('public')->delete($path)) {
                Log::warning('Category image cleanup failed.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
