<?php

declare(strict_types=1);

namespace App\User\Service;

use App\User\Adapter\PasswordHasher;
use App\User\DTO\IssuedPassword;
use App\User\Exception\LastAdministrator;
use App\User\Exception\UserWasModified;
use App\User\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Psr\Clock\ClockInterface;

/** Доступ чужой учётной записи: отключение, включение и новый временный пароль. */
final class UserAccessChanger
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly PasswordHasher $hasher,
        private readonly TemporaryPasswordGenerator $passwords,
    ) {
    }

    public function disable(int $id): void
    {
        $this->apply($id, function () use ($id): void {
            $administrators = $this->users->lockActiveAdministrators();
            $user = $this->users->get($id);
            if ($user->isActiveAdministrator() && 1 === $administrators) {
                throw new LastAdministrator($id);
            }

            $user->disable($this->clock->now());
        });
    }

    public function enable(int $id): void
    {
        $this->apply($id, fn () => $this->users->get($id)->enable($this->clock->now()));
    }

    /** Прежний пароль перестаёт действовать, открытые сессии закрываются: хеш в них больше не совпадает. */
    public function resetPassword(int $id): IssuedPassword
    {
        $password = $this->passwords->generate();
        $email = $this->apply($id, function () use ($id, $password): string {
            $user = $this->users->get($id);
            $user->issueTemporaryPassword($this->hasher->hash($password), $this->clock->now());

            return $user->email();
        });

        return new IssuedPassword($email, $password);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    private function apply(int $id, \Closure $operation): mixed
    {
        try {
            return $this->entityManager->wrapInTransaction($operation);
        } catch (OptimisticLockException $e) {
            throw new UserWasModified($id, $e);
        }
    }
}
