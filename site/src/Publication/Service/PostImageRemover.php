<?php

declare(strict_types=1);

namespace App\Publication\Service;

use App\Publication\Adapter\PostImageStorage;
use App\Publication\Exception\PostImageInUse;
use App\Publication\Repository\PostImageRepository;
use App\Publication\Repository\PostRepository;
use App\Publication\ValueObject\PostImageFile;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Удаляет картинку, на которую сохранённый текст статьи не ссылается. */
final class PostImageRemover
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly PostImageRepository $images,
        private readonly PostImageStorage $storage,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function remove(int $postId, string $imageId): void
    {
        $file = $this->entityManager->wrapInTransaction(function () use ($postId, $imageId): PostImageFile {
            $post = $this->posts->get($postId);
            // Блокировка перечитывает текст: параллельное сохранение статьи уже учтено.
            $this->entityManager->refresh($post, LockMode::PESSIMISTIC_WRITE);
            $image = $this->images->get($postId, $imageId);
            $file = $image->file();
            if ($post->usesImage($file)) {
                throw new PostImageInUse($postId, $imageId);
            }
            $this->images->remove($image);

            return $file;
        });

        // После коммита: откат не должен оставить запись без файла.
        $this->storage->delete($file);
    }
}
