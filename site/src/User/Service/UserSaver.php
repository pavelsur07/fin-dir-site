<?php

declare(strict_types=1);

namespace App\User\Service;

use App\User\Adapter\PasswordHasher;
use App\User\DTO\IssuedPassword;
use App\User\DTO\UserInput;
use App\User\Entity\User;
use App\User\Exception\LastAdministrator;
use App\User\Exception\UserEmailAlreadyTaken;
use App\User\Exception\UserWasModified;
use App\User\Repository\UserRepository;
use App\User\ValueObject\UserEmail;
use App\User\ValueObject\UserRole;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Psr\Clock\ClockInterface;

/** Создание и правка пользователя админки. */
final class UserSaver
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly PasswordHasher $hasher,
        private readonly TemporaryPasswordGenerator $passwords,
    ) {
    }

    /** Пароль придумывает система: администратор передаёт его лично, пользователь меняет при первом входе. */
    public function create(UserInput $input): IssuedPassword
    {
        $role = $input->role ?? throw new \LogicException('User role is required.');
        if ($this->users->emailExists(UserEmail::normalize($input->email))) {
            throw new UserEmailAlreadyTaken();
        }

        $password = $this->passwords->generate();
        $user = new User($input->email, $input->name, $role, $this->hasher->hash($password), $this->clock->now());
        $this->users->save($user);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Гонка между emailExists() и вставкой -- ловит уникальный индекс.
            throw new UserEmailAlreadyTaken($e);
        }

        return new IssuedPassword($user->email(), $password);
    }

    public function edit(int $id, UserInput $input): void
    {
        $role = $input->role ?? throw new \LogicException('User role is required.');
        $version = $input->version ?? throw new \LogicException('User version is required for editing.');

        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $input, $role, $version): void {
                // Сначала блокировка, потом загрузка: решение о роли принимается по свежим данным.
                $administrators = $this->users->lockActiveAdministrators();
                $user = $this->users->get($id);
                $this->entityManager->lock($user, LockMode::OPTIMISTIC, $version);

                if (UserRole::ADMIN !== $role && $user->isActiveAdministrator() && 1 === $administrators) {
                    throw new LastAdministrator($id);
                }

                $email = UserEmail::normalize($input->email);
                if ($email !== $user->email() && $this->users->emailExists($email)) {
                    throw new UserEmailAlreadyTaken();
                }

                $user->edit($email, $input->name, $role, $this->clock->now());
            });
        } catch (OptimisticLockException $e) {
            throw new UserWasModified($id, $e);
        } catch (UniqueConstraintViolationException $e) {
            throw new UserEmailAlreadyTaken($e);
        }
    }
}
