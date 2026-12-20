<?php

declare(strict_types=1);

namespace App\User\Entity;

use App\User\ValueObject\UserEmail;
use App\User\ValueObject\UserRole;
use Doctrine\ORM\Mapping as ORM;

/**
 * Пользователь админки. Пароль приходит сюда только хешем.
 * Удаления нет: доступ закрывается отключением.
 */
#[ORM\Entity]
#[ORM\Table(name: 'user_user')]
#[ORM\UniqueConstraint(name: 'user_user_email_uniq', columns: ['email'])]
class User
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: UserEmail::MAX_LENGTH)]
    private string $email;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 16, enumType: UserRole::class)]
    private UserRole $role;

    #[ORM\Column(length: 255)]
    private string $passwordHash;

    /** Пароль выдал администратор: до смены открыта только страница смены пароля. */
    #[ORM\Column]
    private bool $mustChangePassword = true;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** Оптимистичная блокировка: старая форма не вернёт снятую роль. */
    #[ORM\Column(type: 'integer')]
    #[ORM\Version]
    private int $version = 1;

    public function __construct(string $email, string $name, UserRole $role, string $temporaryPasswordHash, \DateTimeImmutable $now)
    {
        $this->createdAt = $now;
        $this->edit($email, $name, $role, $now);
        $this->issueTemporaryPassword($temporaryPasswordHash, $now);
    }

    public function edit(string $email, string $name, UserRole $role, \DateTimeImmutable $now): void
    {
        $email = UserEmail::normalize($email);
        if (!UserEmail::isValid($email)) {
            throw new \InvalidArgumentException('Invalid user email.');
        }
        if ('' === trim($name)) {
            throw new \InvalidArgumentException('User name must not be empty.');
        }

        $this->email = $email;
        $this->name = trim($name);
        $this->role = $role;
        $this->updatedAt = $now;
    }

    public function issueTemporaryPassword(string $passwordHash, \DateTimeImmutable $now): void
    {
        $this->replacePassword($passwordHash, $now);
        $this->mustChangePassword = true;
    }

    /** Пароль, который пользователь придумал сам. */
    public function changePassword(string $passwordHash, \DateTimeImmutable $now): void
    {
        $this->replacePassword($passwordHash, $now);
        $this->mustChangePassword = false;
    }

    /** Повторное отключение ничего не меняет. */
    public function disable(\DateTimeImmutable $now): void
    {
        if (null !== $this->disabledAt) {
            return;
        }

        $this->disabledAt = $now;
        $this->updatedAt = $now;
    }

    public function enable(\DateTimeImmutable $now): void
    {
        if (null === $this->disabledAt) {
            return;
        }

        $this->disabledAt = null;
        $this->updatedAt = $now;
    }

    public function isActiveAdministrator(): bool
    {
        return UserRole::ADMIN === $this->role && null === $this->disabledAt;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function role(): UserRole
    {
        return $this->role;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function mustChangePassword(): bool
    {
        return $this->mustChangePassword;
    }

    public function isDisabled(): bool
    {
        return null !== $this->disabledAt;
    }

    private function replacePassword(string $passwordHash, \DateTimeImmutable $now): void
    {
        if ('' === $passwordHash) {
            throw new \InvalidArgumentException('Password hash must not be empty.');
        }

        $this->passwordHash = $passwordHash;
        $this->updatedAt = $now;
    }
}
