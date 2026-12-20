<?php

declare(strict_types=1);

namespace App\Publication\Entity;

use App\Publication\ValueObject\PostImageFile;
use Doctrine\ORM\Mapping as ORM;

/** Картинка, загруженная в текст одной статьи. Файлы хранит PostImageStorage. */
#[ORM\Entity]
#[ORM\Table(name: 'publication_post_image')]
#[ORM\Index(name: 'publication_post_image_order_idx', columns: ['post_id', 'created_at', 'id'])]
class PostImage
{
    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $id;

    #[ORM\Column]
    private int $width;

    #[ORM\Column]
    private int $height;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Post::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Post $post,
        PostImageFile $file,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->id = $file->id;
        $this->width = $file->width;
        $this->height = $file->height;
    }

    public function file(): PostImageFile
    {
        return new PostImageFile($this->id, $this->width, $this->height);
    }

    public function post(): Post
    {
        return $this->post;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
