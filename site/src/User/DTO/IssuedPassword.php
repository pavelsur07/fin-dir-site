<?php

declare(strict_types=1);

namespace App\User\DTO;

/** Временный пароль в открытом виде: существует только до конца запроса, показывается один раз. */
final readonly class IssuedPassword
{
    public function __construct(
        public string $email,
        #[\SensitiveParameter]
        public string $password,
    ) {
    }
}
