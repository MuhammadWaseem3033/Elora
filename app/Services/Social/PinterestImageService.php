<?php

namespace App\Services\Social;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

class PinterestImageService
{
    protected const WIDTH = 1000;

    protected const HEIGHT = 1500;

    protected const QUALITY = 95;

    protected const BACKGROUND = '#F5F1EB';

    protected const VERSION = '1.0';

    protected const DIRECTORY =
    'images/social-posts/pinterest';

    protected const DISK = 'public_uploads';

    /**
     * Prepare a Pinterest-compatible image.
     */
    public function prepare(
        string $sourcePath,
        ?string $altText = null
    ): array {

        $disk = Storage::disk(self::DISK);

        $sourcePath = ltrim(
            str_replace('\\', '/', $sourcePath),
            '/'
        );

        // Validate source path.

        if (
            blank($sourcePath) ||
            str_contains($sourcePath, '..') ||
            str_contains($sourcePath, ':') ||
            !$disk->exists($sourcePath)
        ) {
            throw new RuntimeException(
                'Pinterest source image does not exist or is invalid.'
            );
        }

        $sourceFullPath = $disk->path($sourcePath);

        if (!is_file($sourceFullPath)) {
            throw new RuntimeException(
                'Pinterest source must be a local image file.'
            );
        }

        $sourceInfo = @getimagesize($sourceFullPath);

        if (
            $sourceInfo === false ||
            !in_array(
                $sourceInfo['mime'] ?? null,
                [
                    'image/jpeg',
                    'image/png',
                    'image/webp',
                ],
                true
            )
        ) {
            throw new RuntimeException(
                'Unsupported Pinterest source image.'
            );
        }

        // Protect server memory from oversized images.

        if (
            $sourceInfo[0] * $sourceInfo[1] > 25000000 ||
            filesize($sourceFullPath) > 25 * 1024 * 1024
        ) {
            throw new RuntimeException(
                'Pinterest source image exceeds processing limits.'
            );
        }

        // Generate a deterministic image filename.

        $sourceHash = hash_file(
            'sha256',
            $sourceFullPath
        );

        if ($sourceHash === false) {
            throw new RuntimeException(
                'Unable to calculate source image hash.'
            );
        }

        $imageHash = hash('sha256', implode('|', [
            $sourceHash,
            self::VERSION,
            self::WIDTH,
            self::HEIGHT,
            self::QUALITY,
            self::BACKGROUND,
        ]));

        $relativePath = self::DIRECTORY
            . '/' . $imageHash . '.jpg';

        // Prevent concurrent duplicate image generation.

        return Cache::lock(
            'pinterest-image:' . $imageHash,
            120
        )->block(10, function () use (
            $disk,
            $sourcePath,
            $sourceFullPath,
            $sourceHash,
            $sourceInfo,
            $relativePath,
            $altText
        ) {

            $fullPath = $disk->path($relativePath);

            // Reuse an existing valid Pinterest image.

            if ($this->isValidImage($fullPath)) {

                return $this->buildResult(
                    $relativePath,
                    $sourcePath,
                    $sourceHash,
                    $sourceInfo,
                    $altText,
                    true
                );
            }

            $disk->makeDirectory(self::DIRECTORY);

            $temporaryPath = $fullPath
                . '.' . bin2hex(random_bytes(8))
                . '.tmp';

            try {

                $manager = new ImageManager(
                    new Driver()
                );

                $image = $manager->read(
                    $sourceFullPath
                );

                // Resize proportionally without cropping
                // or unnecessary upscaling.

                $image->scaleDown(
                    width: self::WIDTH,
                    height: self::HEIGHT
                );

                // Create Pinterest-sized background.

                $canvas = $manager->create(
                    self::WIDTH,
                    self::HEIGHT
                );

                $canvas->fill(self::BACKGROUND);

                // Center the complete original image.

                $canvas->place(
                    $image,
                    'center'
                );

                // Save high-quality JPEG.

                $canvas->toJpeg(
                    quality: self::QUALITY
                )->save($temporaryPath);

                if (!$this->isValidImage($temporaryPath)) {
                    throw new RuntimeException(
                        'Generated Pinterest image is invalid.'
                    );
                }

                // Publish completed image atomically.

                if (!rename($temporaryPath, $fullPath)) {
                    throw new RuntimeException(
                        'Unable to save Pinterest image.'
                    );
                }

                return $this->buildResult(
                    $relativePath,
                    $sourcePath,
                    $sourceHash,
                    $sourceInfo,
                    $altText,
                    false
                );
            } catch (Throwable $exception) {

                if (is_file($temporaryPath)) {
                    unlink($temporaryPath);
                }

                throw new RuntimeException(
                    'Pinterest image preparation failed.',
                    0,
                    $exception
                );
            }
        });
    }

    /**
     * Validate generated Pinterest image.
     */
    protected function isValidImage(
        string $path
    ): bool {

        if (!is_file($path) || filesize($path) === 0) {
            return false;
        }

        $info = @getimagesize($path);

        return $info !== false
            && $info[0] === self::WIDTH
            && $info[1] === self::HEIGHT
            && ($info['mime'] ?? null) === 'image/jpeg';
    }

    /**
     * Build media information for SocialPostMedia.
     */
    protected function buildResult(
        string $relativePath,
        string $sourcePath,
        string $sourceHash,
        array $sourceInfo,
        ?string $altText,
        bool $reused
    ): array {

        $disk = Storage::disk(self::DISK);

        return [

            'media_type' => 'image',

            'platform' => 'pinterest',

            'disk' => self::DISK,

            'file_path' => $relativePath,

            'mime_type' => 'image/jpeg',

            'alt_text' => filled($altText)
                ? mb_substr(trim($altText), 0, 500)
                : null,

            'width' => self::WIDTH,

            'height' => self::HEIGHT,

            'file_size' => $disk->size($relativePath),

            'sort_order' => 0,

            'is_primary' => true,

            'metadata' => [

                'generator' => 'pinterest_image_service',

                'generator_version' => self::VERSION,

                'source_path' => $sourcePath,

                'source_hash' => $sourceHash,

                'source_width' => $sourceInfo[0],

                'source_height' => $sourceInfo[1],

                'aspect_ratio' => '2:3',

                'quality' => self::QUALITY,

                'background' => self::BACKGROUND,

                'cropped' => false,

                'reused' => $reused,

                'prepared_at' => now()->toIso8601String(),
            ],
        ];
    }
}
