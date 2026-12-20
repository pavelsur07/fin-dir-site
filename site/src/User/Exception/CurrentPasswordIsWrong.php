<?php

declare(strict_types=1);

namespace App\User\Exception;

use App\Shared\Exception\Conflict;

final class CurrentPasswordIsWrong extends \DomainException implements Conflict
{
    public function __construct(public readonly int $userId)
    {
        parent::__construct(\sprintf('Wrong current password for user %d.', $userId));
    }
}
