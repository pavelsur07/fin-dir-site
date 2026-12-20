<?php

declare(strict_types=1);

namespace App\Publication\Query\PostEditData;

use App\Publication\ValueObject\PostCover;
use App\Publication\ValueObject\PostRubric;
use App\Publication\ValueObject\PostStatus;

/**
 * Данные одной статьи для формы редактирования и предпросмотра.
 */
final readonly class PostEditData
{
    public ?PostCover $cover;

    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public ?string $excerpt,
        public string $body,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public PostStatus $status,
        public ?\DateTimeImmutable $publishedAt,
        public int $version,
        public ?string $formTitle = null,
        public ?PostRubric $rubric = null,
        ?string $coverFile = null,
        ?string $coverAlt = null,
        public bool $showOnHome = false,
    ) {
        $this->cover = PostCover::fromColumns($coverFile, $coverAlt);
    }

    /** Slug однажды опубликованной статьи не меняется. */
    public function isSlugLocked(): bool
    {
        return null !== $this->publishedAt;
    }
}
