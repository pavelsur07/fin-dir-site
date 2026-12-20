<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use App\Publication\Exception\PostCoverInvalid;
use App\Publication\Exception\PostImageInvalid;
use App\Publication\ValueObject\PostCover;
use App\Publication\ValueObject\PostCoverCrop;
use Symfony\Component\HttpFoundation\File\File;

final class PostCoverNormalizer
{
    public function __construct(private readonly UploadedImageCodec $codec = new UploadedImageCodec())
    {
    }

    /** @return array{480:string,800:string,1200:string,social:string} */
    public function normalize(File $file, PostCoverCrop $crop): array
    {
        try {
            return $this->variants($this->codec->decode($file), $crop);
        } catch (PostImageInvalid $error) {
            throw new PostCoverInvalid($error->getMessage(), previous: $error);
        }
    }

    /** @return array{480:string,800:string,1200:string,social:string} */
    private function variants(\GdImage $image, PostCoverCrop $crop): array
    {
        if (imagesx($image) < PostCover::WIDTH || imagesy($image) < PostCover::HEIGHT) {
            throw new PostCoverInvalid('Oriented image is smaller than the minimum crop.');
        }
        $rectangle = $crop->rectangle(imagesx($image), imagesy($image));
        $cover = $this->codec->resample($image, PostCover::WIDTH, PostCover::HEIGHT, $rectangle);
        unset($image);

        // Меньшие варианты строятся из того же кадра без повторного сжатия.
        $full = ['x' => 0, 'y' => 0, 'width' => PostCover::WIDTH, 'height' => PostCover::HEIGHT];
        $social = ['x' => 0, 'y' => 22, 'width' => 1200, 'height' => 630];

        return [
            480 => $this->codec->encode($this->codec->resample($cover, 480, 270, $full), 60_000),
            800 => $this->codec->encode($this->codec->resample($cover, 800, 450, $full), 100_000),
            1200 => $this->codec->encode($cover, 200_000),
            'social' => $this->codec->encode($this->codec->resample($cover, 1200, 630, $social), 200_000, true),
        ];
    }
}
