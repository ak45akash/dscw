<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MediaLibraryService
{
    /**
     * @var list<string>
     */
    private array $allowedMimes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    public function disk(): string
    {
        return MediaDisk::name();
    }

    /**
     * @return string Relative path on the media disk
     */
    /** Max width/height (px) for stored images; larger uploads are downscaled. */
    public const MAX_DIMENSION = 1600;

    public const WEBP_QUALITY = 80;

    public const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

    public function storeFile(UploadedFile $file, string $folder = 'media'): string
    {
        if (! in_array($file->getMimeType(), $this->allowedMimes, true)) {
            throw new InvalidArgumentException('Only JPEG, PNG, GIF, and WebP images are allowed.');
        }

        if ($file->getSize() > self::MAX_UPLOAD_BYTES) {
            throw new InvalidArgumentException('Each image must be 10MB or smaller.');
        }

        $folder = trim($folder, '/');
        $directory = $folder.'/'.now()->format('Y/m');

        // Optimize: downscale to max 1600px and convert to WebP so phone
        // visitors never download multi-MB originals. GIFs keep the original
        // file (animation), and any GD failure falls back to the original.
        $optimized = $this->optimizeToWebp($file);
        if ($optimized !== null) {
            $path = $directory.'/'.Str::uuid()->toString().'.webp';
            Storage::disk($this->disk())->put($path, $optimized);

            return $path;
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $filename = Str::uuid()->toString().'.'.$extension;

        return $file->storeAs($directory, $filename, $this->disk());
    }

    /**
     * Return optimized WebP bytes for JPEG/PNG/WebP uploads, or null when
     * optimization is not possible (GIF, no GD/WebP support, decode failure).
     */
    private function optimizeToWebp(UploadedFile $file): ?string
    {
        if ($file->getMimeType() === 'image/gif'
            || ! extension_loaded('gd')
            || ! function_exists('imagewebp')) {
            return null;
        }

        $contents = @file_get_contents($file->getRealPath());
        if ($contents === false) {
            return null;
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            return null;
        }

        try {
            $image = $this->applyExifOrientation($image, $file);

            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1.0, self::MAX_DIMENSION / max($width, $height));

            if ($scale < 1.0) {
                $resized = imagescale(
                    $image,
                    max(1, (int) round($width * $scale)),
                    max(1, (int) round($height * $scale)),
                    IMG_BILINEAR_FIXED
                );
                if ($resized !== false) {
                    imagedestroy($image);
                    $image = $resized;
                }
            }

            // Preserve transparency (PNG/WebP logos etc.).
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);

            ob_start();
            $ok = imagewebp($image, null, self::WEBP_QUALITY);
            $bytes = ob_get_clean();

            return ($ok && is_string($bytes) && $bytes !== '') ? $bytes : null;
        } finally {
            imagedestroy($image);
        }
    }

    private function applyExifOrientation(\GdImage $image, UploadedFile $file): \GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };

        if ($rotated !== false) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    public function storeAsMedia(UploadedFile $file, string $folder = 'media', ?string $alt = null, ?int $userId = null): Media
    {
        $path = $this->storeFile($file, $folder);
        $storedSize = Storage::disk($this->disk())->size($path);

        return Media::query()->create([
            'user_id' => $userId,
            'disk' => $this->disk(),
            'path' => $path,
            'filename' => basename($path),
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => str_ends_with($path, '.webp') ? 'image/webp' : $file->getMimeType(),
            'size' => $storedSize !== false ? (int) $storedSize : (int) $file->getSize(),
            'alt' => $alt,
            'folder' => trim($folder, '/'),
        ]);
    }

    public function delete(?string $path, ?string $disk = null): void
    {
        if (! $path || ! $this->isManagedPath($path)) {
            return;
        }

        Storage::disk($disk ?: $this->disk())->delete($path);
    }

    public function deleteMedia(Media $media): void
    {
        $this->delete($media->path, $media->disk);
        $media->delete();
    }

    public function isManagedPath(?string $path): bool
    {
        if (! is_string($path)) {
            return false;
        }

        foreach (['services/', 'gallery/', 'blog/', 'content/', 'editor/', 'media/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    public function url(?string $path, ?string $fallback = null, ?string $disk = null): ?string
    {
        if (! $path) {
            return $fallback;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        if ($this->isManagedPath($path)) {
            return Storage::disk($disk ?: $this->disk())->url($path);
        }

        return asset($path);
    }
}
