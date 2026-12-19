<?php

declare(strict_types=1);

namespace App\Publication\Service;

use App\Publication\Adapter\PostAiClient;
use App\Publication\DTO\PostAi\PostAiCoverAttempt;
use App\Publication\DTO\PostAi\PostAiPreparation;
use App\Publication\DTO\PostAi\PostAiRequest;
use App\Publication\Entity\PostAiCommand;
use App\Publication\Exception\PostAiFailure;
use App\Publication\Repository\PostAiCommandRepository;
use App\Publication\Repository\PostRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class PostAiPreparationService
{
    public function __construct(
        private readonly PostAiClient $client,
        private readonly PostAiCommandRepository $commands,
        private readonly PostRepository $posts,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<array<string, int|string|null>> */
    public function history(int $postId): array
    {
        $this->commands->purgeExpiredPayloads($this->clock->now()->modify('-30 days'));

        return array_map(static fn (PostAiCommand $command) => [
            'preparation_id' => $command->resourceId(),
            'operation_id' => $command->key(),
            'body_hash' => $command->bodyHash(),
            'article_version' => $command->articleVersion(),
            'created_at' => $command->createdAt()->format(DATE_ATOM),
        ], array_values(array_filter($this->commands->history($postId), static fn (PostAiCommand $command) => null !== $command->resourceId() || [] !== $command->payload())));
    }

    /** @return array<string, mixed> */
    public function prepare(int $postId, PostAiRequest $input): array
    {
        $payload = ['article_id' => (string) $postId, 'article_version' => $input->version, 'title' => $input->title, 'body' => $input->body, 'body_format' => 'markdown', 'rubric' => $input->rubric];
        $command = $this->record($postId, null, $input, $payload);
        $id = $this->deliver($command);

        return $this->queuedPreparation($command, $id);
    }

    /** @return array<string, mixed> */
    public function get(int $postId, string $id): array
    {
        $command = $this->owned($postId, $id);
        try {
            $data = $this->client->get($id);
        } catch (PostAiFailure $error) {
            if ('expired' !== $error->reason) {
                throw $error;
            }
            $data = null;
        }
        try {
            $covers = $this->client->covers($id);
        } catch (PostAiFailure $error) {
            if ('expired' !== $error->reason) {
                throw $error;
            }
            $covers = [];
        }
        try {
            $result = null === $data
                ? new PostAiPreparation($id, (string) $postId, $command->articleVersion(), $command->bodyHash(), 'failed', null, $covers, 'expired')
                : PostAiPreparation::fromArray($data, $covers);
        } catch (\InvalidArgumentException) {
            throw new PostAiFailure('invalid_response');
        }
        if ($result->article_id !== (string) $postId || $result->preparation_id !== $id
            || $result->body_hash !== $command->bodyHash() || $result->article_version !== $command->articleVersion()
        ) {
            throw new PostAiFailure('invalid_response');
        }

        $covers = $this->commands->covers($postId, $id);
        $keys = [];
        $pending = [];
        foreach ($covers as $cover) {
            if (null !== $cover->resourceId()) {
                $keys[$cover->resourceId()] = $cover->key();
            } elseif ([] !== $cover->payload()) {
                $pending[] = $cover->key();
            }
        }
        $view = get_object_vars($result);
        $view['generations'] = array_map(static fn (PostAiCoverAttempt $cover) => get_object_vars($cover) + ['operation_id' => $keys[$cover->generation_id] ?? null], $result->generations);

        return $view + [
            'operation_id' => $command->key(),
            'snapshot_title' => $command->title(),
            'snapshot_rubric' => $command->rubric(),
            'pending_covers' => $pending,
        ];
    }

    /** @return array<string, mixed> */
    public function generate(int $postId, string $id, PostAiRequest $input): array
    {
        $preparation = $this->owned($postId, $id);
        // Saving editorial metadata advances the article version without changing
        // the source text. The current version is checked when recording a new command.
        if ($preparation->bodyHash() !== $input->bodyHash || null === $input->plot) {
            throw new PostAiFailure('stale');
        }
        // Already recorded commands can be replayed after the preparation expires.
        if (null === $this->commands->find($input->key)) {
            $result = $this->get($postId, $id);
            if ('ready' !== $result['status']) {
                throw new PostAiFailure('conflict');
            }
        }
        $command = $this->record($postId, $id, $input, ['approved_story' => $input->plot]);
        $coverId = $this->deliver($command);

        return get_object_vars(new PostAiCoverAttempt($coverId, $id, 'queued', $input->plot)) + ['operation_id' => $command->key()];
    }

    /** @return array{preparation_id: string, generation_id?: string} */
    public function retry(int $postId, string $key): array
    {
        $command = $this->commands->find($key);
        if (null === $command || $command->postId() !== $postId) {
            throw new PostAiFailure('expired');
        }
        $id = $this->deliver($command);

        return null === $command->parentId() ? ['preparation_id' => $id] : ['preparation_id' => $command->parentId(), 'generation_id' => $id];
    }

    public function image(int $postId, string $id, string $attempt): string
    {
        $this->owned($postId, $id);
        foreach ($this->client->covers($id) as $generation) {
            if ($generation->generation_id === $attempt && 'ready' === $generation->status) {
                return $this->client->image($attempt);
            }
        }

        throw new PostAiFailure('expired');
    }

    private function owned(int $postId, string $id): PostAiCommand
    {
        return $this->commands->findPreparation($postId, $id) ?? throw new PostAiFailure('expired');
    }

    /** @param array<string, int|string> $payload */
    private function record(int $postId, ?string $parent, PostAiRequest $input, array $payload): PostAiCommand
    {
        $this->client->assertConfigured();
        $this->commands->purgeExpiredPayloads($this->clock->now()->modify('-30 days'));
        $fingerprint = hash('sha256', json_encode([$postId, $parent, $payload], JSON_THROW_ON_ERROR));
        $command = $this->commands->find($input->key);
        if (null !== $command) {
            if ($command->postId() !== $postId || $command->fingerprint() !== $fingerprint) {
                throw new PostAiFailure('idempotency_conflict');
            }

            return $command;
        }
        $post = $this->posts->get($postId);
        if ($post->version() !== $input->version) {
            throw new PostAiFailure('stale');
        }
        $command = new PostAiCommand($input->key, $post, $parent, $payload, $fingerprint, $this->clock->now(), $input->bodyHash, $input->version, $input->title, $input->rubric);
        $this->commands->save($command);
        try {
            // The command must survive a lost HTTP response before the external call.
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Another request reserved this key. Retrying it reads the winning row.
            throw new PostAiFailure('unavailable');
        }

        return $command;
    }

    private function deliver(PostAiCommand $command): string
    {
        if (null !== $command->resourceId()) {
            return $command->resourceId();
        }
        if ([] === $command->payload() || $command->createdAt() < $this->clock->now()->modify('-30 days')) {
            $command->discardPayload();
            $this->entityManager->flush();
            throw new PostAiFailure('expired');
        }
        $payload = $command->payload();
        try {
            $id = null === $command->parentId()
                ? $this->client->prepare($payload, $command->key())
                : $this->client->generate($command->parentId(), (string) $payload['approved_story'], $command->key());
        } catch (PostAiFailure $error) {
            if (\in_array($error->reason, ['expired', 'invalid_input', 'idempotency_conflict'], true)) {
                $command->discardPayload();
                $this->entityManager->flush();
            }
            throw $error;
        }
        $command->accept($id);
        $this->entityManager->flush();

        return $id;
    }

    /** @return array<string, mixed> */
    private function queuedPreparation(PostAiCommand $command, string $id): array
    {
        return [
            'preparation_id' => $id, 'body_hash' => $command->bodyHash(), 'article_version' => $command->articleVersion(),
            'status' => 'queued', 'result' => null, 'generations' => [], 'operation_id' => $command->key(),
            'snapshot_title' => $command->title(), 'snapshot_rubric' => $command->rubric(),
            'pending_covers' => [],
        ];
    }
}
