<?php

declare(strict_types=1);

namespace App\Tests\Publication\Adapter;

use App\Publication\Adapter\PostImageStorage;
use App\Publication\Adapter\PostUploadDirectory;
use App\Publication\Adapter\UploadedImageCodec;
use App\Publication\Exception\PostImageInvalid;
use App\Tests\Publication\TestPng;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PostImageStorageTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/post-images-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach ($this->stored() as $file) {
            unlink($this->directory.'/'.$file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    /** @return iterable<string, array{int, int, int, int, list<int>}> */
    public static function sizes(): iterable
    {
        yield 'широкая уменьшается' => [3200, 1600, 1600, 800, [480, 800, 1600]];
        yield 'вертикальная ограничена по высоте' => [1000, 2000, 800, 1600, [480, 800]];
        yield 'маленькая не увеличивается' => [300, 200, 300, 200, [300]];
        yield 'крайняя пропорция' => [8000, 2, 1600, 1, [480, 800, 1600]];
    }

    /** @param list<int> $widths */
    #[DataProvider('sizes')]
    public function testProportionsAreKeptAndNothingIsEnlarged(int $width, int $height, int $storedWidth, int $storedHeight, array $widths): void
    {
        $path = TestPng::create($width, $height);
        try {
            $image = $this->storage()->store($path);
        } finally {
            unlink($path);
        }

        self::assertSame([$storedWidth, $storedHeight], [$image->width, $image->height]);
        self::assertSame($widths, array_keys($image->files()));
        self::assertEqualsCanonicalizing(array_values($image->files()), $this->stored());
        foreach ($image->files() as $fileWidth => $name) {
            $size = getimagesize($this->directory.'/'.$name);
            self::assertIsArray($size);
            self::assertSame([$fileWidth, 'image/webp'], [$size[0], $size['mime']]);
        }

        $this->storage()->delete($image);
        self::assertSame([], $this->stored());
    }

    public function testOrientationIsAppliedAndMetadataDropped(): void
    {
        $source = imagecreatetruecolor(400, 200);
        self::assertInstanceOf(\GdImage::class, $source);
        $path = tempnam(sys_get_temp_dir(), 'image');
        self::assertNotFalse($path);
        try {
            imagejpeg($source, $path, 90);
            $exif = "Exif\0\0II\x2a\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0";
            $jpeg = (string) file_get_contents($path);
            file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', \strlen($exif) + 2).$exif.substr($jpeg, 2));
            $image = $this->storage()->store($path);
        } finally {
            unlink($path);
        }

        self::assertSame([200, 400], [$image->width, $image->height]);
        self::assertStringNotContainsStringIgnoringCase('exif', (string) file_get_contents($this->directory.'/'.$image->id.'.webp'));
    }

    /** @return iterable<string, array{\Closure(): string}> */
    public static function invalidFiles(): iterable
    {
        yield 'не изображение' => [static fn (): string => TestPng::notAnImage()];
        yield 'слишком много пикселей' => [static fn (): string => TestPng::create(5000, 4000)];
        yield 'слишком длинная сторона' => [static fn (): string => TestPng::create(8193, 10)];
    }

    /** @param \Closure(): string $create */
    #[DataProvider('invalidFiles')]
    public function testInvalidFileLeavesNothing(\Closure $create): void
    {
        $path = $create();
        try {
            $this->storage()->store($path);
            self::fail('Invalid file was accepted.');
        } catch (PostImageInvalid) {
            self::assertSame([], $this->stored());
        } finally {
            unlink($path);
        }
    }

    private function storage(): PostImageStorage
    {
        return new PostImageStorage(new PostUploadDirectory($this->directory), new UploadedImageCodec());
    }

    /** @return list<string> */
    private function stored(): array
    {
        return is_dir($this->directory) ? array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])) : [];
    }
}
