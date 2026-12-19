<?php

declare(strict_types=1);

namespace App\Publication\DTO\PostAi;

final readonly class PostAiRequest
{
    public string $bodyHash;

    public function __construct(
        public string $body,
        public string $key,
        public int $version,
        public string $title,
        public string $rubric,
        public ?string $plot = null,
    ) {
        $this->bodyHash = hash('sha256', $body);
        if (!mb_check_encoding($body, 'UTF-8') || '' === trim($body) || mb_strlen($body) > 100000
            || !self::validKey($key) || $version < 1 || mb_strlen($title) > 200 || mb_strlen($rubric) > 200
            || (null !== $plot && (!mb_check_encoding($plot, 'UTF-8') || '' === trim($plot) || mb_strlen($plot) > 2000))
        ) {
            throw new \InvalidArgumentException('Invalid preparation input.');
        }
    }

    public static function validKey(string $key): bool
    {
        return 1 === preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $key);
    }
}
