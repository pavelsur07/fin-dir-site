<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Каталог public/uploads/posts: nginx раздаёт его как статику. Имена файлов генерирует сервер. */
final class PostUploadDirectory
{
    public function __construct(#[Autowire('%vf.post_cover.dir%')] private readonly string $directory)
    {
    }

    public function path(string $file): string
    {
        return $this->directory.'/'.$file;
    }

    /**
     * Записывает все файлы либо ни одного.
     *
     * @param array<string, string> $files имя => содержимое
     */
    public function write(array $files): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Cannot create post upload directory.');
        }

        try {
            foreach ($files as $file => $contents) {
                $this->writeFile($file, $contents);
            }
        } catch (\Throwable $e) {
            $this->delete(array_keys($files));

            throw $e;
        }
    }

    /** @param iterable<string> $files */
    public function delete(iterable $files): void
    {
        foreach ($files as $file) {
            $path = $this->path($file);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function writeFile(string $file, string $contents): void
    {
        $path = $this->path($file);
        // Временное имя не соответствует whitelist Nginx. Готовый файл появляется атомарно.
        $temporary = $path.'.tmp';
        try {
            if (strlen($contents) !== file_put_contents($temporary, $contents) || !rename($temporary, $path)) {
                throw new \RuntimeException('Cannot save post upload.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
