<?php

declare(strict_types=1);

namespace App\User\Exception;

use App\Shared\Exception\Conflict;

/** Новый пароль совпал с текущим: временный пароль, который знает администратор, остался бы постоянным. */
final class PasswordWasNotChanged extends \DomainException implements Conflict
{
    public function __construct(public readonly int $userId)
    {
        parent::__construct(\sprintf('New password of user %d equals the current one.', $userId));
    }
}
