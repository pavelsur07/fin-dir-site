<?php

declare(strict_types=1);

namespace App\User\Exception;

use App\Shared\Exception\Conflict;

/** Без адреса в сообщении: email -- персональные данные, в лог он не попадает. */
final class UserEmailAlreadyTaken extends \DomainException implements Conflict
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('User email is already taken.', 0, $previous);
    }
}
