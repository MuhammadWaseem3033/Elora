<?php

namespace Tests\Feature\Social;

use App\Services\Social\PinterestImageService;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;
use Tests\TestCase;

class PinterestImageServiceTest extends TestCase
{
    protected PinterestImageService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',
        ]);

        Storage::fake('public_uploads');

        $this->service = app(
            PinterestImageService::class
        );
    }

    /**
     * Create an isolated test image.
     */
    protected function createImage(
        string $path = 'images/designs/test.jpg',
        int $width = 1080,
        int $height = 1920
    ): string {

        $manager = new ImageManager(new Driver());

        $image = $manager->create($width, $height);

        $image->fill('#B89B78');

        Storage::disk('public_uploads')->put(
            $path,
            (string) $image->toJpeg(95)
        );

        return $path;
    }

    public function test_vertical_image_is_prepared(): void
    {
        $path = $this->createImage();

        $result = $this->service->prepare($path);

        $this->assertSame(1000, $result['width']);
        $this->assertSame(1500, $result['height']);

        $this->assertSame(
            'image/jpeg',
            $result['mime_type']
        );

        $this->assertSame(
            'pinterest',
            $result['platform']
        );

        $this->assertFalse(
            $result['metadata']['cropped']
        );

        Storage::disk('public_uploads')
            ->assertExists($result['file_path']);

        $info = getimagesize(
            Storage::disk('public_uploads')
                ->path($result['file_path'])
        );

        $this->assertSame(1000, $info[0]);
        $this->assertSame(1500, $info[1]);
        $this->assertSame('image/jpeg', $info['mime']);
    }

    public function test_landscape_image_is_supported(): void
    {
        $path = $this->createImage(
            'images/articles/landscape.jpg',
            1920,
            1080
        );

        $result = $this->service->prepare($path);

        $this->assertSame(1000, $result['width']);
        $this->assertSame(1500, $result['height']);

        $this->assertSame(
            1920,
            $result['metadata']['source_width']
        );

        $this->assertSame(
            1080,
            $result['metadata']['source_height']
        );

        $this->assertFalse(
            $result['metadata']['cropped']
        );

        $manager = new ImageManager(new Driver());

        $image = $manager->read(
            Storage::disk('public_uploads')
                ->path($result['file_path'])
        );

        $padding = $image->pickColor(500, 100)->toHex();

        $center = $image->pickColor(500, 750)->toHex();

        $this->assertNotSame($padding, $center);
    }

    public function test_original_image_is_not_modified(): void
    {
        $path = $this->createImage();

        $disk = Storage::disk('public_uploads');

        $originalHash = hash_file(
            'sha256',
            $disk->path($path)
        );

        $result = $this->service->prepare($path);

        $this->assertSame(
            $originalHash,
            hash_file('sha256', $disk->path($path))
        );

        $this->assertNotSame(
            $path,
            $result['file_path']
        );
    }

    public function test_duplicate_image_is_reused(): void
    {
        $path = $this->createImage();

        $first = $this->service->prepare($path);

        $second = $this->service->prepare($path);

        $this->assertSame(
            $first['file_path'],
            $second['file_path']
        );

        $this->assertFalse(
            $first['metadata']['reused']
        );

        $this->assertTrue(
            $second['metadata']['reused']
        );

        $this->assertCount(
            1,
            Storage::disk('public_uploads')->files(
                'images/social-posts/pinterest'
            )
        );
    }

    public function test_changed_source_creates_new_image(): void
    {
        $path = $this->createImage();

        $first = $this->service->prepare($path);

        $this->createImage(
            $path,
            1200,
            1800
        );

        $second = $this->service->prepare($path);

        $this->assertNotSame(
            $first['file_path'],
            $second['file_path']
        );

        $this->assertNotSame(
            $first['metadata']['source_hash'],
            $second['metadata']['source_hash']
        );
    }

    public function test_missing_image_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessage(
            'Pinterest source image does not exist or is invalid.'
        );

        $this->service->prepare(
            'images/designs/missing.jpg'
        );
    }

    public function test_invalid_image_is_rejected(): void
    {
        Storage::disk('public_uploads')->put(
            'images/designs/invalid.jpg',
            'This is not a valid image.'
        );

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessage(
            'Unsupported Pinterest source image.'
        );

        $this->service->prepare(
            'images/designs/invalid.jpg'
        );
    }

    public function test_unsafe_path_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessage(
            'Pinterest source image does not exist or is invalid.'
        );

        $this->service->prepare('../private.jpg');
    }

    public function test_alt_text_is_preserved(): void
    {
        $path = $this->createImage();

        $result = $this->service->prepare(
            $path,
            'Elegant fashion outfit with luxury styling.'
        );

        $this->assertSame(
            'Elegant fashion outfit with luxury styling.',
            $result['alt_text']
        );
    }

    public function test_alt_text_is_limited_to_500_characters(): void
    {
        $path = $this->createImage();

        $result = $this->service->prepare(
            $path,
            str_repeat('a', 600)
        );

        $this->assertSame(
            500,
            mb_strlen($result['alt_text'])
        );
    }

    public function test_generated_media_metadata_is_correct(): void
    {
        $path = $this->createImage();

        $result = $this->service->prepare($path);

        $this->assertSame(
            'image',
            $result['media_type']
        );

        $this->assertSame(
            'public_uploads',
            $result['disk']
        );

        $this->assertTrue(
            $result['is_primary']
        );

        $this->assertGreaterThan(
            0,
            $result['file_size']
        );

        $this->assertSame(
            '2:3',
            $result['metadata']['aspect_ratio']
        );

        $this->assertSame(
            95,
            $result['metadata']['quality']
        );

        $this->assertSame(
            $path,
            $result['metadata']['source_path']
        );
    }

    public function test_invalid_generated_image_is_recreated(): void
    {
        $path = $this->createImage();

        $first = $this->service->prepare($path);

        Storage::disk('public_uploads')->put(
            $first['file_path'],
            'Corrupted image'
        );

        $second = $this->service->prepare($path);

        $this->assertSame(
            $first['file_path'],
            $second['file_path']
        );

        $this->assertFalse(
            $second['metadata']['reused']
        );

        $info = getimagesize(
            Storage::disk('public_uploads')
                ->path($second['file_path'])
        );

        $this->assertSame(1000, $info[0]);
        $this->assertSame(1500, $info[1]);
    }
}
