<?php

declare(strict_types=1);

namespace App\User\Query\UserCredentials;

use App\User\ValueObject\UserRole;

final readonly class UserCredentials
{
    public function __construct(
        public int $id,
        public string $email,
        public string $name,
        public UserRole $role,
        public string $passwordHash,
        public bool $mustChangePassword,
    ) {
    }
}
