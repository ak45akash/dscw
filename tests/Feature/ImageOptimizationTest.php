<?php

namespace Tests\Feature;

use App\Services\MediaLibraryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageOptimizationTest extends TestCase
{
    public function test_large_jpeg_upload_is_resized_and_converted_to_webp(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('big-photo.jpg', 3200, 2400);

        $path = app(MediaLibraryService::class)->storeFile($file, 'services');

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);

        $info = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame('image/webp', $info['mime']);
        $this->assertLessThanOrEqual(1600, $info[0]);
        $this->assertLessThanOrEqual(1600, $info[1]);
        $this->assertSame(1600, $info[0]); // 3200x2400 -> 1600x1200, aspect kept
        $this->assertSame(1200, $info[1]);
    }

    public function test_small_png_upload_becomes_webp_without_upscaling(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('small.png', 800, 600);

        $path = app(MediaLibraryService::class)->storeFile($file, 'gallery');

        $this->assertStringEndsWith('.webp', $path);
        $info = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([800, 600], [$info[0], $info[1]]);
    }

    public function test_upload_over_10mb_is_rejected(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('huge.jpg', 100, 100)->size(11 * 1024);

        $this->expectException(\InvalidArgumentException::class);
        app(MediaLibraryService::class)->storeFile($file, 'services');
    }
}
