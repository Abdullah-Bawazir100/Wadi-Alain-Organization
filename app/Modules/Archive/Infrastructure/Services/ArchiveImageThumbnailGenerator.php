<?php

namespace App\Modules\Archive\Infrastructure\Services;

use GdImage;
use Throwable;

class ArchiveImageThumbnailGenerator
{
    public const MAX_DIMENSION = 360;

    public const WEBP_QUALITY = 80;

    /**
     * @var list<string>
     */
    private const THUMBNAILABLE_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'webp',
        'gif',
        'bmp',
    ];

    /**
     * @var list<string>
     */
    private const THUMBNAILABLE_MIMES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/bmp',
    ];

    public static function isThumbnailableImage(?string $extension, ?string $mimeType = null): bool
    {
        $ext = strtolower(trim((string) $extension));

        if ($ext !== '' && in_array($ext, self::THUMBNAILABLE_EXTENSIONS, true)) {
            return true;
        }

        $mime = strtolower(trim((string) $mimeType));

        return $mime !== '' && in_array($mime, self::THUMBNAILABLE_MIMES, true);
    }

    /**
     * Generate a resized WebP thumbnail from raw raster image bytes using PHP GD.
     * Returns null safely if GD/WebP is unavailable or the input bytes are not a valid image.
     */
    public function generateWebp(
        string $rawImageBytes,
        int $maxDimension = self::MAX_DIMENSION,
        int $quality = self::WEBP_QUALITY,
    ): ?string {
        if ($rawImageBytes === '' || ! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return null;
        }

        try {
            $source = @imagecreatefromstring($rawImageBytes);

            if (! $source instanceof GdImage) {
                return null;
            }

            $source = $this->applyExifOrientation($source, $rawImageBytes);

            $srcWidth = imagesx($source);
            $srcHeight = imagesy($source);

            if ($srcWidth <= 0 || $srcHeight <= 0) {
                imagedestroy($source);

                return null;
            }

            $scale = min(1.0, $maxDimension / max($srcWidth, $srcHeight));
            $targetWidth = max(1, (int) round($srcWidth * $scale));
            $targetHeight = max(1, (int) round($srcHeight * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

            if (! $canvas instanceof GdImage) {
                imagedestroy($source);

                return null;
            }

            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);

            if ($transparent !== false) {
                imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
            }

            imagecopyresampled(
                $canvas,
                $source,
                0,
                0,
                0,
                0,
                $targetWidth,
                $targetHeight,
                $srcWidth,
                $srcHeight
            );

            ob_start();
            $encoded = imagewebp($canvas, null, max(1, min(100, $quality)));
            $webpBytes = ob_get_clean();

            imagedestroy($canvas);
            imagedestroy($source);

            return $encoded && is_string($webpBytes) && $webpBytes !== '' ? $webpBytes : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function applyExifOrientation(GdImage $image, string $rawBytes): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        try {
            $stream = @fopen('php://memory', 'r+');

            if ($stream === false) {
                return $image;
            }

            fwrite($stream, $rawBytes);
            rewind($stream);
            $exif = @exif_read_data($stream);
            fclose($stream);

            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

            $rotated = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => null,
            };

            if ($rotated instanceof GdImage) {
                imagedestroy($image);

                return $rotated;
            }
        } catch (Throwable) {
            // Keep original orientation if EXIF metadata is unreadable
        }

        return $image;
    }
}
