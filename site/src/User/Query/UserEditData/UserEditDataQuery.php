<?php

declare(strict_types=1);

namespace App\User\Query\UserEditData;

use App\User\Entity\User;
use App\User\Exception\UserNotFound;
use Doctrine\ORM\EntityManagerInterface;

final class UserEditDataQuery
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): UserEditData
    {
        /** @var UserEditData|null $data */
        $data = $this->entityManager->createQueryBuilder()
            ->select(\sprintf('NEW %s(u.id, u.name, u.email, u.role, u.disabledAt, u.version)', UserEditData::class))
            ->from(User::class, 'u')
            ->where('u.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $data ?? throw new UserNotFound($id);
    }
}
