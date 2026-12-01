<?php

declare(strict_types=1);

namespace App\Publication\Query\AdminPostCounts;

use App\Publication\Entity\Post;
use App\Publication\ValueObject\PostStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Одна агрегирующая выборка: число статей по статусам.
 */
final class AdminPostCountsQuery
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function get(): AdminPostCounts
    {
        /** @var list<array{status: PostStatus|string, total: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.status AS status, COUNT(p.id) AS total')
            ->from(Post::class, 'p')
            ->groupBy('p.status')
            ->getQuery()
            ->getArrayResult();

        $byStatus = [];
        foreach ($rows as $row) {
            $status = $row['status'] instanceof PostStatus ? $row['status']->value : $row['status'];
            $byStatus[$status] = (int) $row['total'];
        }

        return new AdminPostCounts($byStatus, array_sum($byStatus));
    }
}
