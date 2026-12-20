<?php

declare(strict_types=1);

namespace App\Publication\Exception;

use App\Shared\Exception\Conflict;

final class PostImageLimitReached extends \DomainException implements Conflict
{
    public function __construct(public readonly int $postId)
    {
        parent::__construct(\sprintf('Post %d has the maximum number of images.', $postId));
    }
}
