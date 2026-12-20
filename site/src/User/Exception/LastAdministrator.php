<?php

declare(strict_types=1);

namespace App\User\Exception;

use App\Shared\Exception\Conflict;

/** Без активного администратора управлять пользователями было бы некому. */
final class LastAdministrator extends \DomainException implements Conflict
{
    public function __construct(public readonly int $userId)
    {
        parent::__construct(\sprintf('User %d is the last active administrator.', $userId));
    }
}
