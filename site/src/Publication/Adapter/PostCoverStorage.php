<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use App\Publication\ValueObject\PostCover;
use App\Publication\ValueObject\PostCoverCrop;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\File;

/** Файлы обложек в public/uploads/posts: nginx раздаёт их как статику. */
final class PostCoverStorage
{
    public function __construct(
        #[Autowire('%vf.post_cover.dir%')] private readonly string $directory,
        private readonly PostCoverNormalizer $normalizer,
    ) {
    }

    /** Создаёт варианты прежней обложки, сохраняя исходный PNG доступным. */
    public function optimizeLegacy(string $file): string
    {
        if (!PostCover::isValidFile($file) || !str_ends_with($file, '.png')) {
            throw new \InvalidArgumentException('Invalid legacy post cover filename.');
        }

        return $this->store(new File($this->directory.'/'.$file), new PostCoverCrop(PostCoverCrop::CENTER));
    }

    public function store(File $file, PostCoverCrop $crop): string
    {
        $variants = $this->normalizer->normalize($file, $crop);
        $name = bin2hex(random_bytes(16)).'.webp';
        $files = PostCover::variantFiles($name);
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Cannot create post cover directory.');
        }

        try {
            foreach ($variants as $variant => $contents) {
                $this->write($files[$variant], $contents);
            }
        } catch (\Throwable $e) {
            $this->delete($name);

            throw $e;
        }

        return $name;
    }

    private function write(string $file, string $contents): void
    {
        $path = $this->directory.'/'.$file;
        // Временное имя не соответствует whitelist Nginx. Готовый файл появляется атомарно.
        $temporary = $path.'.tmp';
        try {
            if (strlen($contents) !== file_put_contents($temporary, $contents) || !rename($temporary, $path)) {
                throw new \RuntimeException('Cannot save post cover variant.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /** Удаление прежней обложки после коммита или новых вариантов после ошибки. */
    public function delete(string $file): void
    {
        if (!PostCover::isValidFile($file)) {
            return;
        }

        $files = str_ends_with($file, '.webp') ? PostCover::variantFiles($file) : [$file];
        foreach ($files as $name) {
            $path = $this->directory.'/'.$name;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}
