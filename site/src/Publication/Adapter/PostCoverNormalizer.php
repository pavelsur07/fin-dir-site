<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use App\Publication\Exception\PostCoverInvalid;
use App\Publication\ValueObject\PostCover;
use App\Publication\ValueObject\PostCoverCrop;
use Symfony\Component\HttpFoundation\File\File;

final class PostCoverNormalizer
{
    /** @return array{480:string,800:string,1200:string,social:string} */
    public function normalize(File $file, PostCoverCrop $crop): array
    {
        $path = $file->getPathname();
        if ($file->getSize() > PostCover::MAX_SIZE) {
            throw new PostCoverInvalid('Invalid image file size.');
        }
        $info = @getimagesize($path);
        if (false === $info) {
            throw new PostCoverInvalid('Invalid image.');
        }
        [$width, $height, $type] = $info;
        if ($width < 1 || $height < 1 || $width > PostCover::MAX_SIDE || $height > PostCover::MAX_SIDE || $width * $height > PostCover::MAX_PIXELS) {
            throw new PostCoverInvalid('Image dimensions exceed limits.');
        }

        $orientation = $this->orientation($path, $type);
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (false === $image) {
            throw new PostCoverInvalid('Image cannot be decoded.');
        }
        $image = $this->orient($image, $orientation);
        if (imagesx($image) < PostCover::WIDTH || imagesy($image) < PostCover::HEIGHT) {
            throw new PostCoverInvalid('Oriented image is smaller than the minimum crop.');
        }
        $rectangle = $crop->rectangle(imagesx($image), imagesy($image));
        $cover = $this->resample($image, PostCover::WIDTH, PostCover::HEIGHT, $rectangle);
        unset($image);

        // Меньшие варианты строятся из того же кадра без повторного сжатия.
        $full = ['x' => 0, 'y' => 0, 'width' => PostCover::WIDTH, 'height' => PostCover::HEIGHT];
        $social = ['x' => 0, 'y' => 22, 'width' => 1200, 'height' => 630];

        return [
            480 => $this->encode($this->resample($cover, 480, 270, $full), 60_000),
            800 => $this->encode($this->resample($cover, 800, 450, $full), 100_000),
            1200 => $this->encode($cover, 200_000),
            'social' => $this->encode($this->resample($cover, 1200, 630, $social), 200_000, true),
        ];
    }

    private function orientation(string $path, int $type): int
    {
        if (IMAGETYPE_JPEG === $type) {
            $exif = @exif_read_data($path, 'IFD0');

            return (int) ($exif['Orientation'] ?? 1);
        }
        if (!in_array($type, [IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return 1;
        }
        $contents = file_get_contents($path);
        if (false === $contents) {
            throw new PostCoverInvalid('Image could not be read.');
        }
        $metadata = $this->exifChunk($contents, IMAGETYPE_PNG === $type);
        if (null === $metadata) {
            return 1;
        }
        if (str_starts_with($metadata, "Exif\0\0")) {
            $metadata = substr($metadata, 6);
        }

        // EXIF в PNG/WebP — TIFF-блок. PHP читает его из seekable stream.
        $stream = fopen('php://memory', 'w+b');
        if (false === $stream) {
            throw new \RuntimeException('Cannot open EXIF stream.');
        }
        try {
            fwrite($stream, $metadata);
            rewind($stream);
            $exif = @exif_read_data($stream, 'IFD0');

            return (int) ($exif['Orientation'] ?? 1);
        } finally {
            fclose($stream);
        }
    }

    private function exifChunk(string $contents, bool $png): ?string
    {
        // PNG: big-endian size, type, data, CRC. WebP: RIFF type, little-endian size, data, padding.
        $offset = $png ? 8 : 12;
        $end = strlen($contents);
        if (!$png) {
            $riff = unpack('Vlength', substr($contents, 4, 4));
            if (false === $riff) {
                return null;
            }
            $end = min($end, 8 + (int) $riff['length']);
        }
        while ($offset + 8 <= $end) {
            $header = unpack($png ? 'Nlength/a4type' : 'a4type/Vlength', substr($contents, $offset, 8));
            if (false === $header) {
                return null;
            }
            $length = (int) $header['length'];
            $next = $offset + 8 + $length + ($png ? 4 : $length % 2);
            if ($next > $end) {
                return null;
            }
            if ($header['type'] === ($png ? 'eXIf' : 'EXIF')) {
                $metadata = substr($contents, $offset + 8, $length);
                if ($png && pack('N', crc32('eXIf'.$metadata)) !== substr($contents, $offset + 8 + $length, 4)) {
                    return null;
                }

                return $metadata;
            }
            if ($png && 'IEND' === $header['type']) {
                return null;
            }
            $offset = $next;
        }

        return null;
    }

    private function orient(\GdImage $image, int $orientation): \GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, 4 === $orientation ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };
        if (0 === $angle) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);
        if (false === $rotated) {
            throw new PostCoverInvalid('Image orientation could not be corrected.');
        }

        return $rotated;
    }

    /**
     * @param positive-int                            $width
     * @param positive-int                            $height
     * @param array{x:int,y:int,width:int,height:int} $source
     */
    private function resample(\GdImage $image, int $width, int $height, array $source): \GdImage
    {
        $result = imagecreatetruecolor($width, $height);
        if (false === $result) {
            throw new PostCoverInvalid('Image allocation failed.');
        }
        // Единый белый фон для прозрачных PNG/WebP и JPEG-превью.
        imagefill($result, 0, 0, 0xFFFFFF);
        if (!imagecopyresampled($result, $image, 0, 0, $source['x'], $source['y'], $width, $height, $source['width'], $source['height'])) {
            throw new PostCoverInvalid('Image resize failed.');
        }

        return $result;
    }

    private function encode(\GdImage $image, int $targetBytes, bool $jpeg = false): string
    {
        for ($quality = 82; $quality >= 62; $quality -= 5) {
            ob_start();
            try {
                $encoded = $jpeg ? @imagejpeg($image, null, $quality) : @imagewebp($image, null, $quality);
                $contents = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            if (!$encoded || '' === $contents) {
                throw new PostCoverInvalid('Image encoding failed.');
            }
            if (strlen($contents) <= $targetBytes || 62 === $quality) {
                return $contents;
            }
        }

        throw new \LogicException('Unreachable image quality.');
    }
}
