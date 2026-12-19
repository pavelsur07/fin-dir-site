<?php

declare(strict_types=1);

namespace App\Publication\DTO\PostAi;

use App\Publication\ValueObject\PostSlug;
use App\Publication\ValueObject\PostTitle;

final readonly class PostAiSuggestions
{
    public function __construct(
        public string $meta_title,
        public string $meta_description,
        public string $title,
        public string $excerpt,
        public string $slug,
        public string $image_plot,
    ) {
        foreach ([
            [$meta_title, 70],
            [$meta_description, 170],
            [$title, PostTitle::MAX_LENGTH],
            [$excerpt, 300],
            [$image_plot, 2000],
        ] as [$value, $max]) {
            if ('' === trim($value) || mb_strlen($value) > $max) {
                throw new \InvalidArgumentException('Invalid suggestion.');
            }
        }
        if (!PostSlug::isValid($slug)) {
            throw new \InvalidArgumentException('Invalid slug or plot.');
        }
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $data['image_plot'] = $data['cover_story'] ?? null;
        foreach (['meta_title', 'meta_description', 'title', 'excerpt', 'slug', 'image_plot'] as $name) {
            if (!\is_string($data[$name] ?? null)) {
                throw new \InvalidArgumentException('Missing suggestion.');
            }
        }

        return new self($data['meta_title'], $data['meta_description'], $data['title'], $data['excerpt'], $data['slug'], $data['image_plot']);
    }
}
