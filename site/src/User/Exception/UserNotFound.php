<?php

declare(strict_types=1);

namespace App\User\Exception;

use App\Shared\Exception\NotFound;

final class UserNotFound extends \DomainException implements NotFound
{
    public function __construct(public readonly int $id)
    {
        parent::__construct(\sprintf('User "%d" not found.', $id));
    }
}
