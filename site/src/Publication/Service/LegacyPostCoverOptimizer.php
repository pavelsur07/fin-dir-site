<?php

declare(strict_types=1);

namespace App\Publication\Service;

use App\Publication\Adapter\PostCoverStorage;
use App\Publication\Repository\PostRepository;
use App\Publication\ValueObject\PostCover;
use Doctrine\ORM\EntityManagerInterface;

final class LegacyPostCoverOptimizer
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly PostCoverStorage $covers,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return list<array{id:int,previous:string,current:?string}> */
    public function optimize(bool $apply): array
    {
        $posts = $this->posts->findLegacyCovers();
        $prepared = [];
        $report = [];

        try {
            // Сначала подготавливаем все файлы. Сбой одного PNG не меняет ни одной статьи.
            foreach ($posts as $post) {
                $cover = $post->cover() ?? throw new \LogicException('Legacy post cover is missing.');
                $id = $post->id() ?? throw new \LogicException('Legacy post is not persisted.');
                $file = $apply ? $this->covers->optimizeLegacy($cover->file) : null;
                if (null !== $file) {
                    $prepared[$file] = [$post, $cover->alt];
                }
                $report[] = ['id' => $id, 'previous' => $cover->file, 'current' => $file];
            }

            if ([] !== $prepared) {
                foreach ($prepared as $file => [$post, $alt]) {
                    // Меняется представление прежней картинки, поэтому дата редакционной правки сохраняется.
                    $post->changeCover(new PostCover($file, $alt), $post->updatedAt());
                }
                $this->entityManager->flush();
            }
        } catch (\Throwable $e) {
            foreach (array_keys($prepared) as $file) {
                $this->covers->delete($file);
            }
            // После ошибки до flush управляемые сущности не должны сохранить ссылки на удалённые варианты.
            $this->entityManager->clear();

            throw $e;
        }

        return $report;
    }
}
