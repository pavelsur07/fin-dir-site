<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use App\Publication\ValueObject\PostCover;
use App\Publication\ValueObject\PostCoverCrop;
use Symfony\Component\HttpFoundation\File\File;

/** Файлы обложек: четыре варианта под одним случайным именем. */
final class PostCoverStorage
{
    public function __construct(
        private readonly PostUploadDirectory $directory,
        private readonly PostCoverNormalizer $normalizer,
    ) {
    }

    /** Создаёт варианты прежней обложки, сохраняя исходный PNG доступным. */
    public function optimizeLegacy(string $file): string
    {
        if (!PostCover::isValidFile($file) || !str_ends_with($file, '.png')) {
            throw new \InvalidArgumentException('Invalid legacy post cover filename.');
        }

        return $this->store(new File($this->directory->path($file)), new PostCoverCrop(PostCoverCrop::CENTER));
    }

    public function store(File $file, PostCoverCrop $crop): string
    {
        $variants = $this->normalizer->normalize($file, $crop);
        $name = bin2hex(random_bytes(16)).'.webp';
        $files = [];
        foreach (PostCover::variantFiles($name) as $variant => $variantFile) {
            $files[$variantFile] = $variants[$variant];
        }
        $this->directory->write($files);

        return $name;
    }

    /** Удаление прежней обложки после коммита или новых вариантов после ошибки. */
    public function delete(string $file): void
    {
        if (!PostCover::isValidFile($file)) {
            return;
        }

        $this->directory->delete(str_ends_with($file, '.webp') ? PostCover::variantFiles($file) : [$file]);
    }
}
