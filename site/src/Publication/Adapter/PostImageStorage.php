<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use App\Publication\ValueObject\PostImageFile;
use Symfony\Component\HttpFoundation\File\File;

/** Картинки в тексте статьи: исходные пропорции, без увеличения, рядом с обложками. */
final class PostImageStorage
{
    /** Ориентир размера файла в байтах для ширины, до которой он применяется. */
    private const array TARGET_BYTES = [480 => 80_000, 800 => 150_000, PostImageFile::MAX_OUTPUT_SIDE => 400_000];

    public function __construct(
        private readonly PostUploadDirectory $directory,
        private readonly UploadedImageCodec $codec,
    ) {
    }

    public function store(string $path): PostImageFile
    {
        $source = $this->codec->decode(new File($path));
        $scale = min(1.0, PostImageFile::MAX_OUTPUT_SIDE / max(imagesx($source), imagesy($source)));
        $full = $this->resize($source, max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale)));
        unset($source);

        $image = new PostImageFile(bin2hex(random_bytes(16)), imagesx($full), imagesy($full));
        $contents = [];
        foreach ($image->files() as $width => $name) {
            $variant = $width === $image->width ? $full : $this->resize($full, max(1, $width), max(1, (int) round($image->height * $width / $image->width)));
            $contents[$name] = $this->codec->encode($variant, $this->targetBytes($width));
        }
        $this->directory->write($contents);

        return $image;
    }

    public function delete(PostImageFile $image): void
    {
        $this->directory->delete($image->files());
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private function resize(\GdImage $image, int $width, int $height): \GdImage
    {
        return $this->codec->resample($image, $width, $height, ['x' => 0, 'y' => 0, 'width' => imagesx($image), 'height' => imagesy($image)]);
    }

    private function targetBytes(int $width): int
    {
        foreach (self::TARGET_BYTES as $limit => $bytes) {
            if ($width <= $limit) {
                return $bytes;
            }
        }

        return self::TARGET_BYTES[PostImageFile::MAX_OUTPUT_SIDE];
    }
}
