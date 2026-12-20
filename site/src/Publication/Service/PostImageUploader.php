<?php

declare(strict_types=1);

namespace App\Publication\Service;

use App\Publication\Adapter\PostImageStorage;
use App\Publication\Entity\PostImage;
use App\Publication\Exception\PostImageLimitReached;
use App\Publication\Repository\PostImageRepository;
use App\Publication\Repository\PostRepository;
use App\Publication\ValueObject\PostImageFile;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Картинка в текст статьи. Саму статью не меняет: ссылку на картинку ставит редактор. */
final class PostImageUploader
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly PostImageRepository $images,
        private readonly PostImageStorage $storage,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function upload(int $postId, string $path): PostImageFile
    {
        // Дешёвый отказ до декодирования; точную границу держит проверка под блокировкой.
        $post = $this->posts->get($postId);
        $this->assertLimit($postId);

        // Файл пишется до flush: в базе не должно быть ссылки на несуществующий файл.
        $image = $this->storage->store($path);
        try {
            $this->entityManager->wrapInTransaction(function () use ($post, $postId, $image): void {
                $this->entityManager->lock($post, LockMode::PESSIMISTIC_WRITE);
                $this->assertLimit($postId);
                $this->images->save(new PostImage($post, $image, $this->clock->now()));
            });
        } catch (\Throwable $e) {
            $this->storage->delete($image);

            throw $e;
        }

        return $image;
    }

    private function assertLimit(int $postId): void
    {
        if ($this->images->countFor($postId) >= PostImageFile::MAX_PER_POST) {
            throw new PostImageLimitReached($postId);
        }
    }
}
