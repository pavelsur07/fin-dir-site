<?php

declare(strict_types=1);

namespace App\Publication\Query\PostImages;

use App\Publication\Entity\PostImage;
use App\Publication\ValueObject\PostImageFile;
use Doctrine\ORM\EntityManagerInterface;

/** Картинки одной статьи. Видимость самой статьи проверяет запрос, который её нашёл. */
final class PostImagesQuery
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @return list<PostImageFile> новые первыми; число ограничено PostImageFile::MAX_PER_POST */
    public function forPost(int $postId): array
    {
        /** @var list<PostImageFile> $images */
        $images = $this->entityManager->createQueryBuilder()
            ->select(\sprintf('NEW %s(i.id, i.width, i.height)', PostImageFile::class))
            ->from(PostImage::class, 'i')
            ->where('i.post = :post')
            ->setParameter('post', $postId)
            ->orderBy('i.createdAt', 'DESC')
            ->addOrderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $images;
    }

    /**
     * Карта для MarkdownRenderer: выводятся только эти картинки.
     *
     * @return array<string, array{url: string, width: int, height: int, figure: true, srcset?: string}>
     */
    public function renderMap(int $postId): array
    {
        $map = [];
        foreach ($this->forPost($postId) as $image) {
            $projection = ['url' => $image->url(), 'width' => $image->width, 'height' => $image->height, 'figure' => true];
            $srcset = $image->srcset();
            if (null !== $srcset) {
                $projection['srcset'] = $srcset;
            }
            $map[$image->reference()] = $projection;
        }

        return $map;
    }
}
