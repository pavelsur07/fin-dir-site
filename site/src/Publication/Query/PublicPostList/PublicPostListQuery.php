<?php

declare(strict_types=1);

namespace App\Publication\Query\PublicPostList;

use App\Publication\Entity\Post;
use App\Publication\ValueObject\PostRubric;
use App\Publication\ValueObject\PostStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pagerfanta\Doctrine\ORM\QueryAdapter;
use Pagerfanta\Pagerfanta;
use Pagerfanta\PagerfantaInterface;

/**
 * Опубликованные статьи для сайта. Черновики и архив сюда не попадают никогда:
 * админский список -- отдельный AdminPostListQuery.
 */
final class PublicPostListQuery
{
    public const int PER_PAGE = 12;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return PagerfantaInterface<PublicPostListItem>
     */
    public function paginate(int $page, ?PostRubric $rubric = null): PagerfantaInterface
    {
        $query = $this->published();
        if (null !== $rubric) {
            $query->andWhere('p.rubric = :rubric')->setParameter('rubric', $rubric);
        }

        /** @var PagerfantaInterface<PublicPostListItem> $pager */
        $pager = Pagerfanta::createForCurrentPageWithMaxPerPage(
            new QueryAdapter($query, fetchJoinCollection: false, useOutputWalkers: false),
            $page,
            self::PER_PAGE,
        );

        return $pager;
    }

    /** @return list<PublicPostListItem> */
    public function latest(int $limit): array
    {
        /** @var list<PublicPostListItem> $items */
        $items = $this->published()->setMaxResults($limit)->getQuery()->getResult();

        return $items;
    }

    /**
     * Блок «Газета» на главной: отмеченные владельцем, затем свежие с обложкой, затем свежие без неё.
     * Неполный ряд не показываем: статей меньше лимита -- пустой список, блок не выводится.
     *
     * @return list<PublicPostListItem>
     */
    public function forHome(int $limit = 4): array
    {
        /** @var list<PublicPostListItem> $items */
        $items = $this->published()
            ->addSelect('CASE WHEN p.showOnHome = true THEN 0 WHEN p.coverFile IS NOT NULL THEN 1 ELSE 2 END AS HIDDEN homePriority')
            ->orderBy('homePriority', 'ASC')
            ->addOrderBy('p.publishedAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return \count($items) < $limit ? [] : $items;
    }

    /**
     * Последние статьи для блока "Читайте также".
     *
     * @return list<PublicPostListItem>
     */
    public function latestExcept(int $excludeId, int $limit): array
    {
        /** @var list<PublicPostListItem> $items */
        $items = $this->published()
            ->andWhere('p.id <> :exclude')
            ->setParameter('exclude', $excludeId)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $items;
    }

    /** @return list<PublicPostListItem> */
    public function latestAccountingArticles(): array
    {
        /** @var list<PublicPostListItem> $items */
        $items = $this->published()
            ->andWhere('p.rubric IN (:rubrics)')
            ->setParameter('rubrics', [PostRubric::TAXES->value, PostRubric::REPORTING->value])
            ->setMaxResults(3)
            ->getQuery()
            ->getResult();

        return $items;
    }

    private function published(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select(\sprintf('NEW %s(p.id, p.slug, p.title, p.excerpt, p.publishedAt, p.rubric, LENGTH(p.body), p.coverFile, p.coverAlt)', PublicPostListItem::class))
            ->from(Post::class, 'p')
            ->where('p.status = :published')
            ->setParameter('published', PostStatus::PUBLISHED)
            ->orderBy('p.publishedAt', 'DESC')
            ->addOrderBy('p.id', 'DESC');
    }
}
