<?php

declare(strict_types=1);

namespace App\Publication\Repository;

use App\Publication\Entity\PostAiCommand;
use Doctrine\ORM\EntityManagerInterface;

final class PostAiCommandRepository
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function find(string $key): ?PostAiCommand
    {
        return $this->entityManager->find(PostAiCommand::class, $key);
    }

    public function findPreparation(int $postId, string $resourceId): ?PostAiCommand
    {
        return $this->entityManager->getRepository(PostAiCommand::class)->findOneBy(['post' => $postId, 'resourceId' => $resourceId, 'parentId' => null]);
    }

    /** @return list<PostAiCommand> */
    public function history(int $postId): array
    {
        return $this->entityManager->getRepository(PostAiCommand::class)->findBy(['post' => $postId, 'parentId' => null], ['createdAt' => 'DESC'], 20);
    }

    /** @return list<PostAiCommand> */
    public function covers(int $postId, string $parent): array
    {
        return $this->entityManager->getRepository(PostAiCommand::class)->findBy(['post' => $postId, 'parentId' => $parent]);
    }

    public function purgeExpiredPayloads(\DateTimeImmutable $before): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE publication_post_ai_command SET payload = '[]'::json WHERE key IN (SELECT key FROM publication_post_ai_command WHERE resource_id IS NULL AND created_at < :before AND payload::text <> '[]' LIMIT 100)",
            ['before' => $before],
            ['before' => \Doctrine\DBAL\Types\Types::DATETIME_IMMUTABLE],
        );
    }

    public function save(PostAiCommand $command): void
    {
        $this->entityManager->persist($command);
    }
}
