<?php

declare(strict_types=1);

namespace App\Publication\ValueObject;

/** Картинка в тексте статьи: имена файлов, адреса и ссылка на неё в Markdown. */
final readonly class PostImageFile
{
    public const int MAX_OUTPUT_SIDE = 1600;
    public const int MAX_PER_POST = 100;
    /** Уменьшенные варианты; имена с этими суффиксами пропускает Nginx. */
    public const array SMALL_WIDTHS = [480, 800];
    public const string ID_PATTERN = '[a-f0-9]{32}';
    public const string REFERENCE_PREFIX = 'post-image:';

    public function __construct(
        public string $id,
        public int $width,
        public int $height,
    ) {
        if (1 !== preg_match('/\A'.self::ID_PATTERN.'\z/', $id) || $width < 1 || $height < 1) {
            throw new \InvalidArgumentException('Invalid post image.');
        }
    }

    /** Адрес в Markdown: настоящий URL подставляет сервер. */
    public function reference(): string
    {
        return self::REFERENCE_PREFIX.$this->id;
    }

    /** @return non-empty-array<int, string> ширина => имя файла, по возрастанию */
    public function files(): array
    {
        $files = [];
        foreach (self::SMALL_WIDTHS as $width) {
            if ($width < $this->width) {
                $files[$width] = $this->id.'-'.$width.'.webp';
            }
        }
        $files[$this->width] = $this->id.'.webp';

        return $files;
    }

    public function url(): string
    {
        return PostCover::URL_PREFIX.$this->id.'.webp';
    }

    /** Самый маленький вариант: список картинок в админке. */
    public function thumbnailUrl(): string
    {
        return PostCover::URL_PREFIX.array_values($this->files())[0];
    }

    public function srcset(): ?string
    {
        $files = $this->files();
        if (1 === \count($files)) {
            return null;
        }

        return implode(', ', array_map(
            static fn (int $width, string $file): string => PostCover::URL_PREFIX.$file.' '.$width.'w',
            array_keys($files),
            $files,
        ));
    }
}
