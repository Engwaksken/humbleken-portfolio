<?php

namespace App\Support;

use Filament\Forms\Components\BaseFileUpload;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class ImageCompressor
{
    /**
     * Convert supported raster images to optimized WebP, preserving alpha where present.
     * When GD is unavailable (e.g. an incomplete local PHP setup), callers may keep the original.
     *
     * Images wider or taller than $maxDimension pixels are scaled down to fit. With $trimMargins,
     * blank (transparent or near-white) margins around the artwork are cropped away first, so a
     * logo exported on a large canvas still fills the space it is shown in. Pass $trimWhite = false
     * for light artwork meant for dark backgrounds, so only transparent margins are removed.
     *
     * @return ?string Compressed image bytes, or null when the source is not a supported image.
     */
    public static function compress(string $path, string $mimeType, ?int $maxDimension = null, bool $trimMargins = false, bool $trimWhite = true): ?string
    {
        if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true) || ! extension_loaded('gd')) {
            return null;
        }

        static::ensureMemoryFor($path, $maxDimension);

        $contents = file_get_contents($path);
        $image = $contents === false ? false : @imagecreatefromstring($contents);

        if ($image === false) {
            throw new RuntimeException('The uploaded image could not be decoded.');
        }

        try {
            if (imageistruecolor($image) === false) {
                imagepalettetotruecolor($image);
            }

            if ($trimMargins) {
                $image = static::trimMargins($image, $trimWhite);
            }

            $image = static::fit($image, $maxDimension);

            imagealphablending($image, false);
            imagesavealpha($image, true);
            ob_start();

            if (! imagewebp($image, null, 82)) {
                throw new RuntimeException('The uploaded image could not be compressed.');
            }

            return ob_get_clean() ?: throw new RuntimeException('The compressed image was empty.');
        } finally {
            imagedestroy($image);
        }
    }

    public static function storeUpload(BaseFileUpload $component, TemporaryUploadedFile $file, ?int $maxDimension = null, bool $trimMargins = false, bool $trimWhite = true): ?string
    {
        $compressed = static::compress($file->getRealPath(), $file->getMimeType(), $maxDimension, $trimMargins, $trimWhite);

        if ($compressed === null) {
            return $component->saveUploadedFile($file);
        }

        $path = trim($component->getDirectory().'/'.Str::uuid().'.webp', '/');

        if (! $component->getDisk()->put($path, $compressed, ['visibility' => $component->getVisibility()])) {
            throw new RuntimeException('The uploaded image could not be stored. Please try again.');
        }

        return $path;
    }

    /**
     * Decoded images take about 5 bytes per pixel (plus a resized copy), so a phone photo can
     * exceed PHP's default 128 MB limit. Raise the limit for this request when needed.
     */
    private static function ensureMemoryFor(string $path, ?int $maxDimension): void
    {
        $size = @getimagesize($path);

        if ($size === false) {
            return;
        }

        $pixels = $size[0] * $size[1] + ($maxDimension ? $maxDimension ** 2 : 0);
        $required = memory_get_usage() + (int) ($pixels * 5 * 1.5) + 16 * 1024 * 1024;
        $limit = ini_get('memory_limit');
        $current = $limit === '-1' ? PHP_INT_MAX : static::bytes((string) $limit);

        if ($required > $current) {
            @ini_set('memory_limit', (string) (int) ceil($required / 1048576).'M');
        }
    }

    private static function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtolower(substr(trim($value), -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * Scale an image down so neither side exceeds $maxDimension, keeping transparency.
     */
    private static function fit(\GdImage $image, ?int $maxDimension): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($maxDimension === null || max($width, $height) <= $maxDimension) {
            return $image;
        }

        $scale = $maxDimension / max($width, $height);
        $resized = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagefill($resized, 0, 0, imagecolorallocatealpha($resized, 0, 0, 0, 127));
        imagecopyresampled($resized, $image, 0, 0, 0, 0, imagesx($resized), imagesy($resized), $width, $height);
        imagedestroy($image);

        return $resized;
    }

    /**
     * Crop away transparent or near-white margins. The bounds are found on a small copy (fast even
     * for large exports) and padded slightly so anti-aliased edges are never clipped.
     */
    private static function trimMargins(\GdImage $image, bool $trimWhite = true): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 400 / max($width, $height));
        $sampleWidth = max(1, (int) round($width * $scale));
        $sampleHeight = max(1, (int) round($height * $scale));

        $sample = imagecreatetruecolor($sampleWidth, $sampleHeight);
        imagealphablending($sample, false);
        imagesavealpha($sample, true);
        imagecopyresampled($sample, $image, 0, 0, 0, 0, $sampleWidth, $sampleHeight, $width, $height);

        $left = $sampleWidth;
        $top = $sampleHeight;
        $right = -1;
        $bottom = -1;

        for ($y = 0; $y < $sampleHeight; $y++) {
            for ($x = 0; $x < $sampleWidth; $x++) {
                $rgba = imagecolorat($sample, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F; // 0 = opaque, 127 = transparent.
                $ink = $alpha < 110 && (! $trimWhite || (($rgba >> 16) & 0xFF) < 236 || (($rgba >> 8) & 0xFF) < 236 || ($rgba & 0xFF) < 236);

                if ($ink) {
                    $left = min($left, $x);
                    $right = max($right, $x);
                    $top = min($top, $y);
                    $bottom = max($bottom, $y);
                }
            }
        }

        imagedestroy($sample);

        if ($right < 0) {
            return $image; // Blank image: nothing to trim.
        }

        $pad = 0.02 * max($right - $left + 1, $bottom - $top + 1) + 1;
        $x0 = max(0, (int) floor(($left - $pad) / $scale));
        $y0 = max(0, (int) floor(($top - $pad) / $scale));
        $x1 = min($width, (int) ceil(($right + 1 + $pad) / $scale));
        $y1 = min($height, (int) ceil(($bottom + 1 + $pad) / $scale));

        if ($x0 === 0 && $y0 === 0 && $x1 === $width && $y1 === $height) {
            return $image;
        }

        $cropped = imagecrop($image, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0, 'height' => $y1 - $y0]);

        if ($cropped === false) {
            return $image;
        }

        imagedestroy($image);

        return $cropped;
    }
}
