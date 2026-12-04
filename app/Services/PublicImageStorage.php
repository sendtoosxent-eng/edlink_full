<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PublicImageStorage
{
    public function store(UploadedFile $image, string $directory): string
    {
        // Enforce the same raster-only boundary for every caller, including
        // callers that perform their own form validation.
        $dimensions = $image->isValid() ? @getimagesize($image->getPathname()) : false;
        if (! $image->isValid() || ! in_array($image->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)
            || ! $dimensions || ! in_array($dimensions[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $image->getSize() > 8 * 1024 * 1024 || $dimensions[0] * $dimensions[1] > 40000000) {
            throw \Illuminate\Validation\ValidationException::withMessages(['image' => 'Choose a JPG, PNG or WebP image under 8 MB and 40 megapixels.']);
        }

        $path = $image->store(trim($directory, '/'), 'public');

        if (! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path) || Storage::disk('public')->size($path) < 1) {
            throw new RuntimeException('The image could not be saved to permanent storage. Your existing image was not changed.');
        }

        return $path;
    }

    public function deleteReplacement(?string $oldPath, string $newPath): void
    {
        if ($oldPath && $oldPath !== $newPath) {
            Storage::disk('public')->delete($oldPath);
        }
    }
}
