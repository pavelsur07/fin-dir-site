<?php

declare(strict_types=1);

namespace App\User\Query\UserCredentials;

use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Данные для входа и проверки сессии. Отключённые пользователи не возвращаются. */
final class UserCredentialsQuery
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function findActiveByEmail(string $email): ?UserCredentials
    {
        return $this->findActive('email', $email);
    }

    public function findActiveById(int $id): ?UserCredentials
    {
        return $this->findActive('id', $id);
    }

    /** @param 'email'|'id' $field */
    private function findActive(string $field, string|int $value): ?UserCredentials
    {
        /** @var UserCredentials|null $credentials */
        $credentials = $this->entityManager->createQueryBuilder()
            ->select(\sprintf('NEW %s(u.id, u.email, u.name, u.role, u.passwordHash, u.mustChangePassword)', UserCredentials::class))
            ->from(User::class, 'u')
            ->where('u.'.$field.' = :value')
            ->andWhere('u.disabledAt IS NULL')
            ->setParameter('value', $value)
            ->getQuery()
            ->getOneOrNullResult();

        return $credentials;
    }
}
