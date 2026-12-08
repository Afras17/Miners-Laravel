<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Throwable;

final class AvatarProcessor
{
    /**
     * Redraw the upload as a fresh JPEG and store it under a server chosen name
     * on the private disk. Returns the relative path, e.g. avatars/<uuid7>.jpg.
     */
    public function store(UploadedFile $file): string
    {
        try {
            $image = ImageManager::usingDriver(Driver::class)->decodePath($file->getRealPath());
            // Only decoded pixels survive: appended bytes, comments and EXIF are gone.
            $jpeg = $image->scaleDown(512, 512)->encodeUsingFormat(Format::JPEG, quality: 85)->toString();
        } catch (Throwable) {
            throw ValidationException::withMessages(['avatar' => __('The file could not be read as an image. Please upload a different JPG, PNG or WebP.')]);
        }

        $path = 'avatars/'.Str::uuid7().'.jpg';     // client name and extension never used
        Storage::disk('local')->put($path, $jpeg);  // storage/app/private, outside public/

        return $path;
    }
}
