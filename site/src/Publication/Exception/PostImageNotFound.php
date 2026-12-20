<?php

declare(strict_types=1);

namespace App\Publication\Exception;

use App\Shared\Exception\NotFound;

final class PostImageNotFound extends \DomainException implements NotFound
{
    public function __construct(public readonly int $postId, public readonly string $imageId)
    {
        parent::__construct(\sprintf('Image "%s" of post %d not found.', $imageId, $postId));
    }
}
