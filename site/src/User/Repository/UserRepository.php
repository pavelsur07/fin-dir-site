<?php

declare(strict_types=1);

namespace App\User\Repository;

use App\User\Entity\User;
use App\User\Exception\UserNotFound;
use App\User\ValueObject\UserRole;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class UserRepository
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): User
    {
        return $this->entityManager->find(User::class, $id) ?? throw new UserNotFound($id);
    }

    public function emailExists(string $email): bool
    {
        return $this->entityManager->getRepository(User::class)->count(['email' => $email]) > 0;
    }

    /**
     * Блокирует строки активных администраторов до конца транзакции. Параллельный сценарий ждёт,
     * а затем видит уже изменённые строки: PostgreSQL перепроверяет условие после снятия блокировки.
     */
    public function lockActiveAdministrators(): int
    {
        return \count($this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.role = :role')
            ->andWhere('u.disabledAt IS NULL')
            // Одинаковый порядок блокировок: встречные сценарии не создают deadlock.
            ->orderBy('u.id', 'ASC')
            ->setParameter('role', UserRole::ADMIN)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult());
    }

    /** persist без flush: транзакцией управляет Application Service. */
    public function save(User $user): void
    {
        $this->entityManager->persist($user);
    }
}
