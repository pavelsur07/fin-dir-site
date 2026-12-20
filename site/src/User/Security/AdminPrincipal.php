<?php

declare(strict_types=1);

namespace App\User\Security;

use App\User\Query\UserCredentials\UserCredentials;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Вошедший пользователь админки из базы. Сама Entity о Symfony Security не знает. */
final readonly class AdminPrincipal implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $mustChangePassword,
        private string $email,
        private string $role,
        private string $passwordHash,
    ) {
    }

    public static function fromCredentials(UserCredentials $user): self
    {
        return new self($user->id, $user->name, $user->mustChangePassword, $user->email, $user->role->securityRole(), $user->passwordHash);
    }

    public function getUserIdentifier(): string
    {
        return '' !== $this->email ? $this->email : throw new \LogicException('User email is empty.');
    }

    public function getRoles(): array
    {
        return [$this->role];
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    /** Нужен интерфейсу Symfony 7; открытого пароля здесь не бывает. */
    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    /**
     * В сессию вместо хеша пароля уходит его контрольная сумма: ContextListener сверяет её
     * с текущим хешем и закрывает сессию после смены пароля.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0passwordHash"] = hash('crc32c', $this->passwordHash);

        return $data;
    }
}
