<?php

declare(strict_types=1);

namespace App\Publication\Exception;

use App\Shared\Exception\Conflict;

final class PostImageInUse extends \DomainException implements Conflict
{
    public function __construct(public readonly int $postId, public readonly string $imageId)
    {
        parent::__construct(\sprintf('Image "%s" is used in the text of post %d.', $imageId, $postId));
    }
}
