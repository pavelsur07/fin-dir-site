<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use App\Publication\DTO\PostAi\PostAiCoverAttempt;
use App\Publication\DTO\PostAi\PostAiPreparation;
use App\Publication\Exception\PostAiFailure;
use App\Publication\ValueObject\PostCover;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class PostAiClient
{
    private const string PATH = '/api/v1/editorial/preparations';

    public function __construct(
        #[Autowire(service: 'post_ai.http_client')] private readonly HttpClientInterface $http,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(POST_AI_API_URL)%')] private readonly string $baseUrl,
        #[Autowire('%env(POST_AI_API_TOKEN)%')] private readonly string $token,
    ) {
    }

    public function assertConfigured(): void
    {
        if ('' === $this->token || '' === $this->baseUrl) {
            throw new PostAiFailure('disabled');
        }
        $url = parse_url($this->baseUrl);
        if (false === $url || 'https' !== ($url['scheme'] ?? null) || empty($url['host'])
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || !\in_array($url['path'] ?? '', ['', '/'], true)
        ) {
            throw new PostAiFailure('disabled');
        }
    }

    /** @param array<string, int|string> $payload */
    public function prepare(array $payload, string $key): string
    {
        return $this->receipt($this->json('POST', self::PATH, $payload, $key), 'preparation');
    }

    /** @return array<mixed> */
    public function get(string $id): array
    {
        return $this->json('GET', self::PATH.'/'.rawurlencode($id));
    }

    public function generate(string $id, string $plot, string $key): string
    {
        return $this->receipt($this->json('POST', self::PATH.'/'.rawurlencode($id).'/covers', ['approved_story' => $plot], $key), 'cover');
    }

    /** @return list<PostAiCoverAttempt> */
    public function covers(string $id): array
    {
        $items = $this->json('GET', self::PATH.'/'.rawurlencode($id).'/covers');
        if (!array_is_list($items)) {
            throw new PostAiFailure('invalid_response');
        }
        try {
            $result = [];
            foreach ($items as $item) {
                if (!\is_array($item)) {
                    throw new \InvalidArgumentException('Invalid attempt.');
                }
                $attempt = PostAiCoverAttempt::fromArray($item);
                if ($attempt->preparation_id !== $id) {
                    throw new \InvalidArgumentException('Invalid preparation ID.');
                }
                $result[] = $attempt;
            }

            return $result;
        } catch (\InvalidArgumentException) {
            throw new PostAiFailure('invalid_response');
        }
    }

    /** @param array<mixed> $data */
    private function receipt(array $data, string $resource): string
    {
        $id = $data['id'] ?? null;
        if (!\is_string($id) || !PostAiPreparation::validId($id) || $resource !== ($data['resource'] ?? null)) {
            throw new PostAiFailure('invalid_response');
        }

        return $id;
    }

    public function image(string $attempt): string
    {
        $content = $this->request('GET', '/api/v1/editorial/covers/'.rawurlencode($attempt).'/file', [], null, PostCover::MAX_SIZE, 'image/png');
        $info = @getimagesizefromstring($content);
        if (false === $info || IMAGETYPE_PNG !== $info[2] || PostCover::WIDTH !== $info[0] || PostCover::HEIGHT !== $info[1]
            || false === @imagecreatefromstring($content)
        ) {
            throw new PostAiFailure('invalid_image');
        }

        return $content;
    }

    /**
     * @param array<string, int|string> $payload
     *
     * @return array<mixed>
     */
    private function json(string $method, string $path, array $payload = [], ?string $key = null): array
    {
        try {
            $data = json_decode($this->request($method, $path, $payload, $key, 1_000_000, 'application/json'), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new PostAiFailure('invalid_response');
        }
        if (!\is_array($data)) {
            throw new PostAiFailure('invalid_response');
        }

        return $data;
    }

    /** @param array<string, int|string> $payload */
    private function request(string $method, string $path, array $payload, ?string $key, int $limit, string $accept): string
    {
        $this->assertConfigured();
        $headers = ['X-API-Token' => $this->token, 'Accept' => $accept];
        $options = ['headers' => $headers, 'timeout' => 3.0, 'max_duration' => 8.0, 'max_redirects' => 0, 'buffer' => false];
        if (null !== $key) {
            $options['headers']['Idempotency-Key'] = $key;
            $options['json'] = $payload;
        }
        $started = microtime(true);
        $status = 0;
        try {
            $response = $this->http->request($method, rtrim($this->baseUrl, '/').$path, $options);
            $status = $response->getStatusCode();
            $failed = $status < 200 || $status >= 300;
            $type = $response->getHeaders(false)['content-type'][0] ?? '';
            if (!$failed && $accept !== strtolower(trim(explode(';', $type)[0]))) {
                $response->cancel();
                throw new PostAiFailure('invalid_response');
            }
            $content = '';
            foreach ($this->http->stream($response) as $chunk) {
                $content .= $chunk->getContent();
                if (\strlen($content) > $limit) {
                    $response->cancel();
                    throw new PostAiFailure('invalid_response');
                }
            }

            if ($failed) {
                $failure = json_decode($content, true);
                $code = \is_array($failure) ? ($failure['code'] ?? null) : null;
                throw new PostAiFailure(match ($code) {
                    'idempotency_conflict' => 'idempotency_conflict', 'budget_exceeded' => 'budget_exceeded', 'invalid_token', 'insufficient_scope' => 'access', default => match ($status) {
                        404, 410 => 'expired', 409 => 'conflict', 429 => 'rate_limited', 422 => 'invalid_input', default => 'unavailable',
                    },
                });
            }

            return $content;
        } catch (ExceptionInterface) {
            throw new PostAiFailure('unavailable');
        } finally {
            $this->logger->info('Article AI API request', ['method' => $method, 'status' => $status, 'duration_ms' => (int) ((microtime(true) - $started) * 1000), 'operation_id' => $key]);
        }
    }
}
