<?php

declare(strict_types=1);

namespace App\Publication\Entity;

use App\Publication\Exception\PostCannotBeTransitioned;
use App\Publication\Exception\PostSlugIsLocked;
use App\Publication\ValueObject\PostCover;
use App\Publication\ValueObject\PostImageFile;
use App\Publication\ValueObject\PostRubric;
use App\Publication\ValueObject\PostSlug;
use App\Publication\ValueObject\PostStatus;
use App\Publication\ValueObject\PostTitle;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'publication_post')]
#[ORM\UniqueConstraint(name: 'publication_post_slug_uniq', columns: ['slug'])]
#[ORM\Index(name: 'publication_post_status_idx', columns: ['status'])]
#[ORM\Index(name: 'publication_post_rubric_idx', columns: ['rubric'])]
class Post
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: PostTitle::MAX_LENGTH)]
    private string $title;

    #[ORM\Column(length: PostSlug::MAX_LENGTH)]
    private string $slug;

    #[ORM\Column(length: 300, nullable: true)]
    private ?string $excerpt;

    #[ORM\Column(type: 'text')]
    private string $body;

    #[ORM\Column(length: 16, enumType: PostStatus::class)]
    private PostStatus $status = PostStatus::DRAFT;

    #[ORM\Column(length: 70, nullable: true)]
    private ?string $metaTitle;

    #[ORM\Column(length: 170, nullable: true)]
    private ?string $metaDescription;

    /** Свой заголовок формы вопроса под статьёй; пусто -- общий заголовок из настроек. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $formTitle;

    #[ORM\Column(length: 32, nullable: true, enumType: PostRubric::class)]
    private ?PostRubric $rubric;

    /** Имя файла обложки в public/uploads/posts; пусто -- в списке показывается заглушка. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $coverFile = null;

    #[ORM\Column(length: PostCover::ALT_MAX_LENGTH, nullable: true)]
    private ?string $coverAlt = null;

    /** Отмечена владельцем для блока «Газета» на главной. Черновик с отметкой на сайт не попадает. */
    #[ORM\Column(options: ['default' => false])]
    private bool $showOnHome = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** Дата первой публикации. При снятии с публикации сохраняется. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: 'integer')]
    #[ORM\Version]
    private int $version = 1;

    public function __construct(
        string $title,
        string $slug,
        ?string $excerpt,
        string $body,
        ?string $metaTitle,
        ?string $metaDescription,
        \DateTimeImmutable $now,
        ?string $formTitle = null,
        ?PostRubric $rubric = null,
    ) {
        $this->title = self::requireTitle($title);
        $this->slug = self::requireSlug($slug);
        $this->excerpt = $excerpt;
        $this->body = $body;
        $this->metaTitle = $metaTitle;
        $this->metaDescription = $metaDescription;
        $this->formTitle = $formTitle;
        $this->rubric = $rubric;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function edit(
        string $title,
        ?string $excerpt,
        string $body,
        ?string $metaTitle,
        ?string $metaDescription,
        \DateTimeImmutable $now,
        ?string $formTitle = null,
        ?PostRubric $rubric = null,
    ): void {
        if (PostStatus::PUBLISHED === $this->status && '' === trim($body)) {
            throw new \InvalidArgumentException('Published post body must not be empty.');
        }

        $this->title = self::requireTitle($title);
        $this->excerpt = $excerpt;
        $this->body = $body;
        $this->metaTitle = $metaTitle;
        $this->metaDescription = $metaDescription;
        $this->formTitle = $formTitle;
        $this->rubric = $rubric;
        $this->updatedAt = $now;
    }

    public function changeSlug(string $slug, \DateTimeImmutable $now): void
    {
        if ($slug === $this->slug) {
            return;
        }

        if (null !== $this->publishedAt) {
            throw new PostSlugIsLocked($this->id);
        }

        $this->slug = self::requireSlug($slug);
        $this->updatedAt = $now;
    }

    /**
     * Обложка вместе с alt или null -- снять. Без alt обложку не поставить:
     * картинка без описания недоступна для экранных дикторов.
     */
    public function changeCover(?PostCover $cover, \DateTimeImmutable $now): void
    {
        if (null !== $cover) {
            if (!PostCover::isValidFile($cover->file)) {
                throw new \InvalidArgumentException(\sprintf('Invalid post cover file "%s".', $cover->file));
            }

            $alt = trim($cover->alt);
            if ('' === $alt || mb_strlen($alt) > PostCover::ALT_MAX_LENGTH) {
                throw new \InvalidArgumentException('Post cover alt must be 1..160 characters.');
            }
            $cover = new PostCover($cover->file, $alt);
        }

        if ($cover?->file === $this->coverFile && $cover?->alt === $this->coverAlt) {
            return;
        }

        $this->coverFile = $cover?->file;
        $this->coverAlt = $cover?->alt;
        $this->updatedAt = $now;
    }

    /** Отметить статью для блока «Газета» на главной или снять отметку. */
    public function changeHomeVisibility(bool $showOnHome, \DateTimeImmutable $now): void
    {
        if ($showOnHome === $this->showOnHome) {
            return;
        }

        $this->showOnHome = $showOnHome;
        $this->updatedAt = $now;
    }

    public function publish(\DateTimeImmutable $now): void
    {
        if (!$this->beginTransition(PostStatus::PUBLISHED)) {
            return;
        }

        if ('' === trim($this->body)) {
            throw new PostCannotBeTransitioned($this->id, $this->status, PostStatus::PUBLISHED, 'body is empty');
        }

        $this->status = PostStatus::PUBLISHED;
        $this->publishedAt ??= $now;
        $this->updatedAt = $now;
    }

    public function unpublish(\DateTimeImmutable $now): void
    {
        // ARCHIVED → DRAFT разрешён, но это restore(), а не снятие с публикации.
        if (PostStatus::ARCHIVED === $this->status) {
            throw new PostCannotBeTransitioned($this->id, $this->status, PostStatus::DRAFT, 'use restore');
        }

        $this->transitionTo(PostStatus::DRAFT, $now);
    }

    public function archive(\DateTimeImmutable $now): void
    {
        $this->transitionTo(PostStatus::ARCHIVED, $now);
    }

    /** Из архива статья возвращается черновиком: публиковать её снова -- отдельное решение. */
    public function restore(\DateTimeImmutable $now): void
    {
        if (PostStatus::PUBLISHED === $this->status) {
            throw new PostCannotBeTransitioned($this->id, $this->status, PostStatus::DRAFT, 'use unpublish');
        }

        $this->transitionTo(PostStatus::DRAFT, $now);
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    /** Ссылается ли сохранённый текст на картинку: такую удалять нельзя. */
    public function usesImage(PostImageFile $image): bool
    {
        return str_contains($this->body, $image->reference());
    }

    public function cover(): ?PostCover
    {
        return PostCover::fromColumns($this->coverFile, $this->coverAlt);
    }

    public function status(): PostStatus
    {
        return $this->status;
    }

    public function publishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function version(): int
    {
        return $this->version;
    }

    private function transitionTo(PostStatus $target, \DateTimeImmutable $now): void
    {
        if (!$this->beginTransition($target)) {
            return;
        }

        $this->status = $target;
        $this->updatedAt = $now;
    }

    /**
     * Повтор перехода в текущий статус -- no-op: повторный POST ничего не ломает.
     *
     * @return bool false, если статья уже в целевом статусе
     */
    private function beginTransition(PostStatus $target): bool
    {
        if ($target === $this->status) {
            return false;
        }

        if (!$this->status->canTransitionTo($target)) {
            throw new PostCannotBeTransitioned($this->id, $this->status, $target);
        }

        return true;
    }

    private static function requireTitle(string $title): string
    {
        $title = trim($title);

        if ('' === $title || mb_strlen($title) > PostTitle::MAX_LENGTH) {
            throw new \InvalidArgumentException('Post title must be 1..200 characters.');
        }

        return $title;
    }

    private static function requireSlug(string $slug): string
    {
        if (!PostSlug::isValid($slug)) {
            throw new \InvalidArgumentException(\sprintf('Invalid post slug "%s".', $slug));
        }

        return $slug;
    }
}
