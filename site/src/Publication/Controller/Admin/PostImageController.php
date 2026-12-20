<?php

declare(strict_types=1);

namespace App\Publication\Controller\Admin;

use App\Publication\Exception\PostImageInUse;
use App\Publication\Exception\PostImageInvalid;
use App\Publication\Exception\PostImageLimitReached;
use App\Publication\Query\PostEditData\PostEditDataQuery;
use App\Publication\Query\PostImages\PostImagesQuery;
use App\Publication\Service\PostImageRemover;
use App\Publication\Service\PostImageUploader;
use App\Publication\ValueObject\PostImageFile;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Картинки в тексте статьи: JSON для редактора. */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/posts/{id}/images', name: 'admin_post_image_', requirements: ['id' => '\d+', 'image' => PostImageFile::ID_PATTERN])]
final class PostImageController extends AbstractController
{
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(int $id, PostEditDataQuery $posts, PostImagesQuery $images): JsonResponse
    {
        $posts->get($id);

        return $this->respond(['items' => array_map($this->item(...), $images->forPost($id))]);
    }

    #[Route('', name: 'upload', methods: ['POST'])]
    public function upload(int $id, Request $request, PostImageUploader $uploader): JsonResponse
    {
        $this->checkToken($id, $request);
        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->failure('Выберите файл JPEG, PNG или WebP до 12 МБ.');
        }

        try {
            return $this->respond($this->item($uploader->upload($id, $file->getPathname())), Response::HTTP_CREATED);
        } catch (PostImageInvalid) {
            return $this->failure('Не удалось обработать файл. Нужен JPEG, PNG или WebP до 12 МБ, до 16 Мп и 8192 px на сторону.');
        } catch (PostImageLimitReached) {
            return $this->failure(\sprintf('В статье уже %d картинок. Удалите неиспользуемые.', PostImageFile::MAX_PER_POST), Response::HTTP_CONFLICT);
        }
    }

    #[Route('/{image}/delete', name: 'delete', methods: ['POST'])]
    public function delete(int $id, string $image, Request $request, PostImageRemover $remover): JsonResponse
    {
        $this->checkToken($id, $request);
        try {
            $remover->remove($id, $image);
        } catch (PostImageInUse) {
            return $this->failure('Картинка есть в сохранённом тексте. Уберите её из текста, сохраните статью и повторите.', Response::HTTP_CONFLICT);
        }

        return $this->respond([]);
    }

    private function checkToken(int $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid('post-image-'.$id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /** @return array{id: string, reference: string, url: string, thumbnail: string, width: int, height: int} */
    private function item(PostImageFile $image): array
    {
        return [
            'id' => $image->id,
            'reference' => $image->reference(),
            'url' => $image->url(),
            'thumbnail' => $image->thumbnailUrl(),
            'width' => $image->width,
            'height' => $image->height,
        ];
    }

    private function failure(string $message, int $status = Response::HTTP_UNPROCESSABLE_ENTITY): JsonResponse
    {
        return $this->respond(['message' => $message], $status);
    }

    /** @param array<string, mixed> $data */
    private function respond(array $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
