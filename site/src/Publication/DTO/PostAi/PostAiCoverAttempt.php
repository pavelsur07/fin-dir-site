<?php

declare(strict_types=1);

namespace App\Publication\DTO\PostAi;

final readonly class PostAiCoverAttempt
{
    public function __construct(
        public string $generation_id,
        public string $preparation_id,
        public string $status,
        public string $image_plot,
        public ?string $error_code = null,
        public bool $retryable = false,
        public ?string $alt = null,
    ) {
        if (!PostAiPreparation::validId($generation_id) || !PostAiPreparation::validId($preparation_id)
            || '' === trim($image_plot) || mb_strlen($image_plot) > 2000
            || (null !== $alt && ('' === trim($alt) || mb_strlen($alt) > 160))
        ) {
            throw new \InvalidArgumentException('Invalid cover attempt.');
        }
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $id = $data['id'] ?? null;
        $parent = $data['preparation_id'] ?? null;
        $plot = $data['approved_story'] ?? null;
        $alt = $data['alt'] ?? null;
        if (!\is_string($id) || !\is_string($parent) || !\is_string($plot) || (null !== $alt && !\is_string($alt))) {
            throw new \InvalidArgumentException('Invalid cover attempt.');
        }
        [$status, $error, $retryable] = PostAiPreparation::state($data);

        return new self($id, $parent, $status, $plot, $error, $retryable, $alt);
    }
}
