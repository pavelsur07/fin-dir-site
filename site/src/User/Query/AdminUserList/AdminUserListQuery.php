<?php

declare(strict_types=1);

namespace App\User\Query\AdminUserList;

use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Все пользователи админки, включая отключённых. Их единицы, поэтому без пагинации. */
final class AdminUserListQuery
{
    private const int LIMIT = 200;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return list<AdminUserListItem>
     */
    public function all(): array
    {
        /** @var list<AdminUserListItem> $items */
        $items = $this->entityManager->createQueryBuilder()
            ->select(\sprintf('NEW %s(u.id, u.name, u.email, u.role, u.mustChangePassword, u.disabledAt, u.createdAt)', AdminUserListItem::class))
            ->from(User::class, 'u')
            ->orderBy('u.name', 'ASC')
            ->addOrderBy('u.id', 'ASC')
            ->setMaxResults(self::LIMIT)
            ->getQuery()
            ->getResult();

        return $items;
    }
}
