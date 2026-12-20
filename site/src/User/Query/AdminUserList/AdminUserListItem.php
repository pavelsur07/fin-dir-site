<?php

declare(strict_types=1);

namespace App\User\Query\AdminUserList;

use App\User\ValueObject\UserRole;

final readonly class AdminUserListItem
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public UserRole $role,
        public bool $mustChangePassword,
        public ?\DateTimeImmutable $disabledAt,
        public \DateTimeImmutable $createdAt,
    ) {
    }
}
