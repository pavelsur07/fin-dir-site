<?php

declare(strict_types=1);

namespace App\User\Exception;

use App\Shared\Exception\Conflict;

/** Пользователя сохранили в другой вкладке/сессии после того, как его открыли на редактирование. */
final class UserWasModified extends \DomainException implements Conflict
{
    public function __construct(public readonly int $userId, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('User %d was modified concurrently.', $userId), 0, $previous);
    }
}
