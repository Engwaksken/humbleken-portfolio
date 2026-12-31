<?php

namespace App\Filament\Support;

use App\Support\ImageCompressor;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * The image field shared by services, projects, articles and pages.
 *
 * Large photos are scaled down in the browser before they are sent, so they fit within PHP's
 * upload_max_filesize (often only 2 MB), and are compressed to WebP on the server.
 */
class ImageUpload
{
    /** Largest original a person may choose, in kilobytes. */
    public const MAX_KILOBYTES = 10240;

    /** Saved images that staff may preview: one file directly inside a known upload folder. */
    public const PATH_PATTERN = '(?:branding|service-samples|project-samples|article-images)/[A-Za-z0-9_-]+\.(?:webp|png|jpe?g|ico)';

    public static function make(string $name, string $directory, int $maxDimension = 1600): FileUpload
    {
        return FileUpload::make($name)
            ->disk('public')
            ->directory($directory)
            ->visibility('public')
            ->image()
            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
            ->maxSize(self::MAX_KILOBYTES)
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth((string) $maxDimension)
            ->automaticallyResizeImagesToHeight((string) $maxDimension)
            ->automaticallyUpscaleImagesWhenResizing(false)
            ->getUploadedFileUsing(fn (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array => static::storedFile($component, $file, $storedFileNames))
            ->saveUploadedFileUsing(fn (BaseFileUpload $component, TemporaryUploadedFile $file): ?string => ImageCompressor::storeUpload($component, $file, $maxDimension));
    }

    /**
     * A saved file for the form preview, loaded from a staff-only address on the host the panel
     * is open on. Filament's default links to APP_URL/storage, which never loads when the panel
     * is opened on another host or port, or when the storage symlink is missing, and it drops
     * data: URLs. This also covers images of unpublished records, which have no public address.
     *
     * @return array{name: string, size: int, type: string, url: string}|null
     */
    public static function storedFile(BaseFileUpload $component, string $file, string|array|null $storedFileNames = null): ?array
    {
        try {
            $disk = $component->getDisk();

            if (preg_match('#^'.self::PATH_PATTERN.'$#D', $file) !== 1 || ! $disk->exists($file)) {
                return null;
            }

            $name = is_array($storedFileNames) ? ($storedFileNames[$file] ?? null) : $storedFileNames;

            return [
                'name' => $name ?: basename($file),
                'size' => $disk->size($file),
                'type' => $disk->mimeType($file) ?: 'application/octet-stream',
                'url' => route('admin.stored-images.show', ['path' => $file]),
            ];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
