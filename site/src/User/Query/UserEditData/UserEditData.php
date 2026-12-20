<?php

declare(strict_types=1);

namespace App\User\Query\UserEditData;

use App\User\ValueObject\UserRole;

final readonly class UserEditData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public UserRole $role,
        public ?\DateTimeImmutable $disabledAt,
        public int $version,
    ) {
    }
}
