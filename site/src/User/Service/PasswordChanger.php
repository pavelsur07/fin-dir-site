<?php

declare(strict_types=1);

namespace App\User\Service;

use App\User\Adapter\PasswordHasher;
use App\User\DTO\PasswordChangeInput;
use App\User\Exception\CurrentPasswordIsWrong;
use App\User\Exception\PasswordWasNotChanged;
use App\User\Exception\UserWasModified;
use App\User\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Psr\Clock\ClockInterface;

/** Пользователь меняет собственный пароль. */
final class PasswordChanger
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly PasswordHasher $hasher,
    ) {
    }

    public function change(int $id, PasswordChangeInput $input): void
    {
        $user = $this->users->get($id);
        if (!$this->hasher->matches($user->passwordHash(), $input->currentPassword)) {
            throw new CurrentPasswordIsWrong($id);
        }
        if ($this->hasher->matches($user->passwordHash(), $input->newPassword)) {
            throw new PasswordWasNotChanged($id);
        }

        $user->changePassword($this->hasher->hash($input->newPassword), $this->clock->now());

        try {
            $this->entityManager->flush();
        } catch (OptimisticLockException $e) {
            // Администратор сбросил пароль или отключил запись, пока форма проверялась.
            throw new UserWasModified($id, $e);
        }
    }
}
