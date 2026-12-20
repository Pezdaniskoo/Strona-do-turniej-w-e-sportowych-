<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImageUpload
{
    public static function store(Request $request, string $field, string $directory): string|false|null
    {
        $file = $request->file($field);
        if (! $file || ! app()->isProduction()) {
            return $file?->store($directory, 'local');
        }

        $source = $file->getRealPath();
        $size = @getimagesize($source);
        if (! $size || $size[0] < 1 || $size[0] > 2048 || $size[1] < 1 || $size[1] > 2048
            || ! in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw ValidationException::withMessages([$field => __('limits.image')]);
        }

        $png = $size[2] === IMAGETYPE_PNG;
        $decode = $png ? 'imagecreatefrompng' : 'imagecreatefromjpeg';
        $encode = $png ? 'imagepng' : 'imagejpeg';
        abort_unless(function_exists($decode) && function_exists($encode), 503, __('limits.unavailable'));
        $image = @$decode($source);
        if (! $image) {
            throw ValidationException::withMessages([$field => __('limits.image')]);
        }
        imageresolution($image, 96, 96);
        if ($png) {
            imagesavealpha($image, true);
        }

        // Encode only decoded pixels, without the original metadata or trailing bytes.
        ob_start();
        try {
            $ok = @$encode($image, null, $png ? 6 : 85);
            abort_unless($ok && ob_get_length(), 503, __('limits.unavailable'));
            if (ob_get_length() > 512 * 1024) {
                throw ValidationException::withMessages([$field => __('limits.encoded_size')]);
            }
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $path = $directory.'/'.Str::random(40).($png ? '.png' : '.jpg');

        return Storage::disk('local')->put($path, $bytes) ? $path : false;
    }
}
