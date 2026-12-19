<?php

declare(strict_types=1);

namespace App\Publication\ValueObject;

/** Обложка статьи с обязательным alt. Новые обложки имеют адаптивные варианты. */
final readonly class PostCover
{
    public const int WIDTH = 1200;
    public const int HEIGHT = 675;
    public const int MAX_SIZE = 12_000_000;
    public const int MAX_SIDE = 8192;
    public const int MAX_PIXELS = 16_000_000;
    public const int ALT_MAX_LENGTH = 160;
    /** Имя генерирует сервер; PNG — ранее сохранённые обложки. */
    public const string FILE_PATTERN = '/\A[a-f0-9]{32}\.(?:png|webp)\z/';
    public const string URL_PREFIX = '/uploads/posts/';

    public function __construct(
        public string $file,
        public string $alt,
    ) {
    }

    /** Проекции читают две nullable-колонки: обложка есть, только если есть файл. */
    public static function fromColumns(?string $file, ?string $alt): ?self
    {
        return null === $file ? null : new self($file, (string) $alt);
    }

    public static function isValidFile(string $file): bool
    {
        return 1 === preg_match(self::FILE_PATTERN, $file);
    }

    /** @return array{480:string,800:string,1200:string,social:string} */
    public static function variantFiles(string $file): array
    {
        $base = substr($file, 0, -5);

        return [480 => $base.'-480.webp', 800 => $base.'-800.webp', 1200 => $file, 'social' => $base.'-social.jpg'];
    }

    public function url(): string
    {
        return self::URL_PREFIX.$this->file;
    }

    public function srcset(): ?string
    {
        if (!str_ends_with($this->file, '.webp')) {
            return null;
        }

        $files = self::variantFiles($this->file);

        return self::URL_PREFIX.$files[480].' 480w, '.self::URL_PREFIX.$files[800].' 800w, '.$this->url().' 1200w';
    }

    public function socialUrl(): string
    {
        return str_ends_with($this->file, '.webp') ? self::URL_PREFIX.self::variantFiles($this->file)['social'] : $this->url();
    }
}
