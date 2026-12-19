<?php

declare(strict_types=1);

namespace App\Publication\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'publication_post_ai_command')]
#[ORM\Index(name: 'publication_post_ai_history_idx', columns: ['post_id', 'created_at'])]
#[ORM\Index(name: 'publication_post_ai_resource_idx', columns: ['resource_id'])]
class PostAiCommand
{
    /** @param array<string, int|string> $payload */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 36)]
        private string $key,
        #[ORM\ManyToOne(targetEntity: Post::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Post $post,
        #[ORM\Column(length: 36, nullable: true)]
        private ?string $parentId,
        #[ORM\Column(type: 'json')]
        private array $payload,
        #[ORM\Column(length: 64)]
        private string $fingerprint,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(length: 64)]
        private string $bodyHash,
        #[ORM\Column]
        private int $articleVersion,
        #[ORM\Column(length: 200)]
        private string $title,
        #[ORM\Column(length: 200)]
        private string $rubric,
    ) {
    }

    #[ORM\Column(length: 36, nullable: true)]
    private ?string $resourceId = null;

    public function key(): string
    {
        return $this->key;
    }

    public function postId(): ?int
    {
        return $this->post->id();
    }

    public function parentId(): ?string
    {
        return $this->parentId;
    }

    public function resourceId(): ?string
    {
        return $this->resourceId;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    public function bodyHash(): string
    {
        return $this->bodyHash;
    }

    public function articleVersion(): int
    {
        return $this->articleVersion;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function rubric(): string
    {
        return $this->rubric;
    }

    /** @return array<string, int|string> */
    public function payload(): array
    {
        return $this->payload;
    }

    public function discardPayload(): void
    {
        $this->payload = [];
    }

    public function accept(string $resourceId): void
    {
        $this->resourceId = $resourceId;
        $this->payload = [];
    }
}
