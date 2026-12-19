<?php

declare(strict_types=1);

namespace App\Tests\Publication\Adapter;

use App\Publication\Adapter\PostCoverNormalizer;
use App\Publication\Exception\PostCoverInvalid;
use App\Publication\ValueObject\PostCoverCrop;
use App\Tests\Publication\TestPng;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File;

final class PostCoverNormalizerTest extends TestCase
{
    public function testSelectedCropIsAppliedToAllVariants(): void
    {
        $source = imagecreatetruecolor(2400, 1200);
        self::assertInstanceOf(\GdImage::class, $source);
        imagefill($source, 0, 0, 0xFF0000);
        imagefilledrectangle($source, 1200, 0, 2399, 1199, 0x0000FF);
        $path = tempnam(sys_get_temp_dir(), 'cover');
        self::assertNotFalse($path);
        try {
            self::assertTrue(imagepng($source, $path));
            $variants = (new PostCoverNormalizer())->normalize(new File($path), new PostCoverCrop('100,50,100'));
            foreach ($variants as $contents) {
                $image = imagecreatefromstring($contents);
                self::assertInstanceOf(\GdImage::class, $image);
                $this->assertBlue($image, 10, 10);
                $this->assertBlue($image, imagesx($image) - 10, imagesy($image) - 10);
            }
            self::assertTrue(imagewebp($source, $path, 90));
            $variants = (new PostCoverNormalizer())->normalize(new File($path), new PostCoverCrop('0,50,100'));
            $image = imagecreatefromstring($variants[1200]);
            self::assertInstanceOf(\GdImage::class, $image);
            self::assertGreaterThan(220, (imagecolorat($image, 10, 10) >> 16) & 255);
        } finally {
            unlink($path);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function exifFormats(): iterable
    {
        yield 'JPEG' => ['jpeg'];
        yield 'PNG' => ['png'];
        yield 'WebP' => ['webp'];
    }

    #[DataProvider('exifFormats')]
    public function testExifOrientationIsAppliedBeforeCropAndRemoved(string $format): void
    {
        $source = imagecreatetruecolor(1600, 1200);
        self::assertInstanceOf(\GdImage::class, $source);
        imagefill($source, 0, 0, 0xFF0000);
        imagefilledrectangle($source, 800, 0, 1599, 1199, 0x0000FF);
        $path = tempnam(sys_get_temp_dir(), 'cover');
        self::assertNotFalse($path);
        try {
            self::assertTrue(match ($format) {
                'jpeg' => imagejpeg($source, $path, 90),
                'png' => imagepng($source, $path),
                'webp' => imagewebp($source, $path, 90),
                default => false,
            });
            // EXIF TIFF IFD0: orientation 6 (90° clockwise).
            $tiff = "II\x2a\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0";
            $original = (string) file_get_contents($path);
            file_put_contents($path, $this->withExif($original, $tiff, $format));
            $variants = (new PostCoverNormalizer())->normalize(new File($path), new PostCoverCrop('50,100,0'));
            $cover = imagecreatefromstring($variants[1200]);
            self::assertInstanceOf(\GdImage::class, $cover);
            $this->assertBlue($cover, 10, 10);
            $this->assertBlue($cover, 1190, 665);
            self::assertStringNotContainsString('Exif', $variants['social']);
        } finally {
            unlink($path);
        }
    }

    private function withExif(string $image, string $tiff, string $format): string
    {
        if ('jpeg' === $format) {
            $exif = "Exif\0\0".$tiff;

            return substr($image, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($image, 2);
        }
        if ('png' === $format) {
            $chunk = pack('N', strlen($tiff)).'eXIf'.$tiff.pack('N', crc32('eXIf'.$tiff));

            return substr($image, 0, 33).$chunk.substr($image, 33);
        }
        // WebP extended header: EXIF flag and canvas dimensions (1600 × 1200 minus one).
        $vp8x = 'VP8X'.pack('V', 10)."\x08\0\0\0\x3F\x06\0\xAF\x04\0";
        $chunks = $vp8x.substr($image, 12).'EXIF'.pack('V', strlen($tiff)).$tiff;

        return 'RIFF'.pack('V', strlen($chunks) + 4).'WEBP'.$chunks;
    }

    public function testTruncatedJpegIsRejected(): void
    {
        $source = imagecreatetruecolor(1200, 675);
        self::assertInstanceOf(\GdImage::class, $source);
        $path = tempnam(sys_get_temp_dir(), 'cover');
        self::assertNotFalse($path);
        try {
            self::assertTrue(imagejpeg($source, $path, 90));
            file_put_contents($path, substr((string) file_get_contents($path), 0, 800));
            self::assertIsArray(getimagesize($path));
            $this->expectException(PostCoverInvalid::class);
            (new PostCoverNormalizer())->normalize(new File($path), new PostCoverCrop(PostCoverCrop::CENTER));
        } finally {
            unlink($path);
        }
    }

    /** @return iterable<string, array{int,int}> */
    public static function invalidDimensions(): iterable
    {
        yield 'oversized pixel count' => [5000, 4000];
        yield 'oversized side' => [8193, 675];
        yield 'too small' => [800, 1600];
    }

    #[DataProvider('invalidDimensions')]
    public function testInvalidDimensionsAreRejected(int $width, int $height): void
    {
        $path = TestPng::create($width, $height);
        try {
            $this->expectException(PostCoverInvalid::class);
            (new PostCoverNormalizer())->normalize(new File($path), new PostCoverCrop(PostCoverCrop::CENTER));
        } finally {
            unlink($path);
        }
    }

    public function testTruncatedImageIsRejected(): void
    {
        $path = TestPng::create(1200, 675);
        try {
            file_put_contents($path, substr((string) file_get_contents($path), 0, 33));
            $this->expectException(PostCoverInvalid::class);
            (new PostCoverNormalizer())->normalize(new File($path), new PostCoverCrop(PostCoverCrop::CENTER));
        } finally {
            unlink($path);
        }
    }

    private function assertBlue(\GdImage $image, int $x, int $y): void
    {
        $color = imagecolorat($image, $x, $y);
        self::assertGreaterThan(220, $color & 255);
        self::assertLessThan(30, ($color >> 16) & 255);
    }
}
