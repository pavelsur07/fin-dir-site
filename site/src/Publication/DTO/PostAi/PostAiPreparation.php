<?php

declare(strict_types=1);

namespace App\Publication\DTO\PostAi;

final readonly class PostAiPreparation
{
    /** @param list<PostAiCoverAttempt> $generations */
    public function __construct(
        public string $preparation_id,
        public string $article_id,
        public int $article_version,
        public string $body_hash,
        public string $status,
        public ?PostAiSuggestions $result,
        public array $generations,
        public ?string $error_code = null,
        public bool $retryable = false,
    ) {
        if (!self::validId($preparation_id) || $article_version < 1
            || 1 !== preg_match('/\A[a-f0-9]{64}\z/', $body_hash)
            || ('ready' === $status && null === $result)
        ) {
            throw new \InvalidArgumentException('Invalid preparation.');
        }
    }

    /**
     * @param array<mixed>             $data
     * @param list<PostAiCoverAttempt> $covers
     */
    public static function fromArray(array $data, array $covers): self
    {
        $id = $data['id'] ?? null;
        $post = $data['article_id'] ?? null;
        $version = $data['article_version'] ?? null;
        $hash = $data['body_sha256'] ?? null;
        $result = $data['suggestions'] ?? null;
        if (!\is_string($id) || !\is_string($post) || !\is_int($version) || !\is_string($hash)
            || (null !== $result && !\is_array($result))
        ) {
            throw new \InvalidArgumentException('Invalid preparation.');
        }
        [$status, $error, $retryable] = self::state($data);

        return new self($id, $post, $version, $hash, $status, null === $result ? null : PostAiSuggestions::fromArray($result), $covers, $error, $retryable);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array{string, ?string, bool}
     */
    public static function state(array $data): array
    {
        $status = match ($data['status'] ?? null) {
            'queued' => 'queued',
            'running' => 'processing',
            'succeeded' => 'ready',
            'failed' => 'failed',
            'outcome_unknown' => 'outcome_unknown',
            default => throw new \InvalidArgumentException('Invalid status.'),
        };
        $error = $data['error'] ?? null;
        if (\in_array($status, ['failed', 'outcome_unknown'], true)) {
            if (!\is_array($error) || !\is_string($error['code'] ?? null) || !\is_bool($error['retryable'] ?? null)
                || 1 !== preg_match('/\A[a-z_]{1,64}\z/', $error['code'])
            ) {
                throw new \InvalidArgumentException('Invalid error.');
            }

            return [$status, $error['code'], $error['retryable']];
        }

        return [$status, null, false];
    }

    public static function validId(string $id): bool
    {
        return 1 === preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/', $id);
    }
}
