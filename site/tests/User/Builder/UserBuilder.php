<?php

declare(strict_types=1);

namespace App\Tests\User\Builder;

use App\User\Entity\User;
use App\User\ValueObject\UserRole;

final class UserBuilder
{
    /** Пароль, который подходит к хешу по умолчанию. */
    public const string PASSWORD = 'test-password';
    private const string PASSWORD_HASH = '$2y$04$ncG.14osDqjpuYWd5d/KSOc5.0NWcAmgPrNU0QsF0vnS0D.GCqfxq';

    private string $email = 'admin@example.test';
    private string $name = 'Тестовый администратор';
    private UserRole $role = UserRole::ADMIN;
    private bool $temporaryPassword = false;
    private bool $disabled = false;

    public static function anAdmin(): self
    {
        return new self();
    }

    public static function anEditor(): self
    {
        $builder = new self();
        $builder->email = 'editor@example.test';
        $builder->name = 'Тестовый редактор';
        $builder->role = UserRole::EDITOR;

        return $builder;
    }

    public function withEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function withName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function withTemporaryPassword(): self
    {
        $this->temporaryPassword = true;

        return $this;
    }

    public function disabled(): self
    {
        $this->disabled = true;

        return $this;
    }

    public function build(): User
    {
        $now = new \DateTimeImmutable('2026-12-20 10:00:00');
        $user = new User($this->email, $this->name, $this->role, self::PASSWORD_HASH, $now);
        if (!$this->temporaryPassword) {
            $user->changePassword(self::PASSWORD_HASH, $now);
        }
        if ($this->disabled) {
            $user->disable($now);
        }

        return $user;
    }
}
