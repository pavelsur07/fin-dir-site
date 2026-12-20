<?php

declare(strict_types=1);

namespace App\User\Adapter;

use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/** Тот же алгоритм, которым firewall проверяет пароль при входе (password_hashers в security.yaml). */
final class PasswordHasher
{
    public function __construct(private readonly PasswordHasherFactoryInterface $factory)
    {
    }

    public function hash(#[\SensitiveParameter] string $password): string
    {
        return $this->hasher()->hash($password);
    }

    public function matches(string $hash, #[\SensitiveParameter] string $password): bool
    {
        return $this->hasher()->verify($hash, $password);
    }

    private function hasher(): PasswordHasherInterface
    {
        return $this->factory->getPasswordHasher(PasswordAuthenticatedUserInterface::class);
    }
}
