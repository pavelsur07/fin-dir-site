<?php

declare(strict_types=1);

namespace App\Publication\Repository;

use App\Publication\Entity\PostImage;
use App\Publication\Exception\PostImageNotFound;
use Doctrine\ORM\EntityManagerInterface;

final class PostImageRepository
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** Картинка ищется только внутри своей статьи. */
    public function get(int $postId, string $id): PostImage
    {
        return $this->entityManager->getRepository(PostImage::class)->findOneBy(['id' => $id, 'post' => $postId])
            ?? throw new PostImageNotFound($postId, $id);
    }

    public function countFor(int $postId): int
    {
        return $this->entityManager->getRepository(PostImage::class)->count(['post' => $postId]);
    }

    public function save(PostImage $image): void
    {
        $this->entityManager->persist($image);
    }

    public function remove(PostImage $image): void
    {
        $this->entityManager->remove($image);
    }
}
