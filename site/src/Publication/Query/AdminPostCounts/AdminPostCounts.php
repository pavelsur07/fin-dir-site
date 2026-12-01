<?php

declare(strict_types=1);

namespace App\Publication\Query\AdminPostCounts;

use App\Publication\ValueObject\PostStatus;

/**
 * Счётчики вкладок списка статей.
 */
final readonly class AdminPostCounts
{
    /**
     * @param array<string, int> $byStatus число статей по значению PostStatus
     */
    public function __construct(
        public array $byStatus,
        public int $total,
    ) {
    }

    public function of(PostStatus $status): int
    {
        return $this->byStatus[$status->value] ?? 0;
    }
}
