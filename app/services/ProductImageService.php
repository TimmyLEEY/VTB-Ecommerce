<?php

namespace App\Services;

use GdImage;
use RuntimeException;
use Throwable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImageService
{
    private const MAX_FILE_SIZE = 10485760;

    private const MAX_PIXELS = 12000000;

    private const MAX_DIMENSION = 6000;

    public function process(
        UploadedFile $file,
        string $directory = 'products'
    ): array {

        if (!in_array($directory, [
            'products',
            'categories',
            'collections',
        ], true)) {
            throw new RuntimeException(
                'Invalid image storage directory.'
            );
        }

        if (
            !extension_loaded('gd') ||
            !function_exists('imagewebp') ||
            !(gd_info()['WebP Support'] ?? false)
        ) {
            throw new RuntimeException(
                'GD with WebP support is required.'
            );
        }

        if (
            !$file->isValid() ||
            $file->getSize() > self::MAX_FILE_SIZE
        ) {
            $this->fail(
                'Upload a valid image smaller than 10 MB.'
            );
        }

        $path = $file->getRealPath();

        $info = @getimagesize($path);

        if (!$info) {
            $this->fail('The uploaded file is not a valid image.');
        }

        $width = (int) $info[0];
        $height = (int) $info[1];

        if (
            $width < 1 ||
            $height < 1 ||
            $width > self::MAX_DIMENSION ||
            $height > self::MAX_DIMENSION ||
            ($width * $height) > self::MAX_PIXELS
        ) {
            $this->fail(
                'The image exceeds the supported dimensions.'
            );
        }

        $this->ensureMemoryAvailable($width, $height);

        $source = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };

        if (!$source instanceof GdImage) {
            $this->fail(
                'Only valid JPEG, PNG and WebP images are supported.'
            );
        }

        $written = [];

        $base = $directory . '/'
            . now()->format('Y/m') . '/'
            . Str::uuid();

        try {
            $source = $this->normalizeOrientation(
                $source,
                $path,
                $info[2]
            );

            $width = imagesx($source);
            $height = imagesy($source);

            $versions = [
                'thumbnail_path' => [
                    'dimension' => 320,
                    'quality' => 78,
                    'suffix' => 'thumb',
                ],
                'medium_path' => [
                    'dimension' => 800,
                    'quality' => 82,
                    'suffix' => 'medium',
                ],
                'image_path' => [
                    'dimension' => 1600,
                    'quality' => 85,
                    'suffix' => 'large',
                ],
            ];

            $result = [];

            foreach ($versions as $key => $version) {

                $destination = $base . '-'
                    . $version['suffix'] . '.webp';

                $image = $this->resize(
                    $source,
                    $version['dimension']
                );

                try {
                    $contents = $this->encodeWebp(
                        $image,
                        $version['quality']
                    );

                    $written[] = $destination;

                    $saved = Storage::disk('public')->put(
                        $destination,
                        $contents
                    );

                    if (!$saved) {
                        throw new RuntimeException(
                            'Unable to save optimized image.'
                        );
                    }

                    $result[$key] = $destination;

                    if ($key === 'image_path') {
                        $result['width'] = imagesx($image);
                        $result['height'] = imagesy($image);
                        $result['file_size'] = strlen($contents);
                    }
                } finally {
                    unset($image);
                }
            }

            return $result;

        } catch (Throwable $exception) {

            $this->deleteGeneratedFiles($written);

            throw $exception;

        } finally {
            unset($source);
        }
    }

    private function resize(
        GdImage $source,
        int $maximumDimension
    ): GdImage {

        $width = imagesx($source);
        $height = imagesy($source);

        $ratio = min(
            1,
            $maximumDimension / max($width, $height)
        );

        $newWidth = max(
            1,
            (int) round($width * $ratio)
        );

        $newHeight = max(
            1,
            (int) round($height * $ratio)
        );

        $image = imagecreatetruecolor(
            $newWidth,
            $newHeight
        );

        if (!$image instanceof GdImage) {
            throw new RuntimeException(
                'Unable to allocate resized image.'
            );
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha(
            $image,
            0,
            0,
            0,
            127
        );

        imagefill($image, 0, 0, $transparent);

        $copied = imagecopyresampled(
            $image,
            $source,
            0,
            0,
            0,
            0,
            $newWidth,
            $newHeight,
            $width,
            $height
        );

        if (!$copied) {
            throw new RuntimeException(
                'Unable to resize image.'
            );
        }

        return $image;
    }

    private function encodeWebp(
        GdImage $image,
        int $quality
    ): string {

        ob_start();

        try {
            $success = imagewebp($image, null, $quality);

            $contents = ob_get_contents();

        } finally {
            ob_end_clean();
        }

        if (
            !$success ||
            !is_string($contents) ||
            strlen($contents) < 12 ||
            substr($contents, 0, 4) !== 'RIFF' ||
            substr($contents, 8, 4) !== 'WEBP'
        ) {
            throw new RuntimeException(
                'Unable to encode WebP image.'
            );
        }

        return $contents;
    }

    private function normalizeOrientation(
        GdImage $source,
        string $path,
        int $type
    ): GdImage {

        if (
            $type !== IMAGETYPE_JPEG ||
            !function_exists('exif_read_data')
        ) {
            return $source;
        }

        $exif = @exif_read_data($path);

        $orientation = (int) ($exif['Orientation'] ?? 1);

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($source, IMG_FLIP_HORIZONTAL);
        }

        if ($orientation === 4) {
            imageflip($source, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        if ($angle === 0) {
            return $source;
        }

        $rotated = imagerotate($source, $angle, 0);

        if (!$rotated instanceof GdImage) {
            throw new RuntimeException(
                'Unable to correct image orientation.'
            );
        }

        return $rotated;
    }

    private function ensureMemoryAvailable(
        int $width,
        int $height
    ): void {

        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '-1') {
            return;
        }

        $unit = strtolower(substr($limit, -1));

        $number = (float) $limit;

        $bytes = match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };

        $estimated = ($width * $height * 12)
            + (32 * 1024 * 1024);

        if (
            memory_get_usage(true) + $estimated > $bytes
        ) {
            $this->fail(
                'This image is too large to process. '
                . 'Please upload a smaller photograph.'
            );
        }
    }

    public function deleteGeneratedFiles(array $paths): void
    {
        foreach ($paths as $path) {

            if (!is_string($path)) {
                continue;
            }

            if (!preg_match(
                '~^(products|categories|collections)/'
                . '\d{4}/\d{2}/'
                . '[a-f0-9-]{36}-'
                . '(thumb|medium|large)\.webp$~D',
                $path
            )) {
                continue;
            }

            try {
                Storage::disk('public')->delete($path);

            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'image' => $message,
        ]);
    }
}