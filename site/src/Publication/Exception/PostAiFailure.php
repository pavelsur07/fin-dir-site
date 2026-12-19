<?php

declare(strict_types=1);

namespace App\Publication\Exception;

final class PostAiFailure extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
