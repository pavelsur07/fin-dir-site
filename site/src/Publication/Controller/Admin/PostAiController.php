<?php

declare(strict_types=1);

namespace App\Publication\Controller\Admin;

use App\Publication\DTO\PostAi\PostAiRequest;
use App\Publication\Exception\PostAiFailure;
use App\Publication\Query\PostEditData\PostEditDataQuery;
use App\Publication\Service\PostAiPreparationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/posts/{id}/ai', name: 'admin_post_ai_', requirements: ['id' => '\d+', 'preparation' => '[a-zA-Z0-9_-]{1,128}', 'attempt' => '[a-zA-Z0-9_-]{1,128}'])]
final class PostAiController extends AbstractController
{
    public function __construct(
        private readonly PostEditDataQuery $posts,
        private readonly PostAiPreparationService $assistant,
    ) {
    }

    #[Route('', name: 'history', methods: ['GET'])]
    public function history(int $id): Response
    {
        return $this->respond($id, fn () => ['items' => $this->assistant->history($id)]);
    }

    #[Route('', name: 'prepare', methods: ['POST'])]
    public function prepare(int $id, Request $request): Response
    {
        $this->checkToken($id, $request);

        return $this->respond($id, fn () => $this->assistant->prepare($id, $this->input($request)), 202);
    }

    #[Route('/retry/{key}', name: 'retry', requirements: ['key' => '[a-z0-9-]{36}'], methods: ['POST'])]
    public function retry(int $id, string $key, Request $request): Response
    {
        $this->checkToken($id, $request);

        return $this->respond($id, fn () => $this->assistant->retry($id, $key), 202);
    }

    #[Route('/{preparation}', name: 'status', methods: ['GET'])]
    public function status(int $id, string $preparation): Response
    {
        return $this->respond($id, fn () => $this->assistant->get($id, $preparation));
    }

    #[Route('/{preparation}/covers', name: 'generate', methods: ['POST'])]
    public function generate(int $id, string $preparation, Request $request): Response
    {
        $this->checkToken($id, $request);

        return $this->respond($id, fn () => $this->assistant->generate($id, $preparation, $this->input($request, true)), 202);
    }

    #[Route('/{preparation}/covers/{attempt}/image', name: 'image', methods: ['GET'])]
    public function image(int $id, string $preparation, string $attempt): Response
    {
        return $this->respond($id, fn () => new Response($this->assistant->image($id, $preparation, $attempt), 200, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }

    private function checkToken(int $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid('post-ai-'.$id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function input(Request $request, bool $cover = false): PostAiRequest
    {
        $payload = $request->getPayload();

        return new PostAiRequest($payload->getString('body'), $payload->getString('key'), $payload->getInt('version'), $payload->getString('title'), $payload->getString('rubric'), $cover ? $payload->getString('image_plot') : null);
    }

    /** @param \Closure(): mixed $operation */
    private function respond(int $id, \Closure $operation, int $status = 200): Response
    {
        $this->posts->get($id);
        try {
            $result = $operation();
            $response = $result instanceof Response ? $result : new JsonResponse($result, $status);
        } catch (\InvalidArgumentException) {
            $response = $this->error('invalid_input');
        } catch (PostAiFailure $error) {
            $response = $this->error($error->reason);
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function error(string $reason): JsonResponse
    {
        [$status, $message] = match ($reason) {
            'disabled' => [503, 'ИИ-помощник ещё не настроен.'],
            'expired' => [404, 'Задание или изображение недоступно.'],
            'stale' => [409, 'Текст изменился. Подготовьте статью заново.'],
            'idempotency_conflict' => [409, 'Ключ уже связан с другой командой. Обновите результаты.'],
            'budget_exceeded' => [429, 'Исчерпан бюджет генерации.'],
            'access' => [503, 'Проверьте доступ сайта к сервису ИИ.'],
            'conflict' => [409, 'Операцию пока нельзя выполнить. Обновите состояние задания.'],
            'rate_limited' => [429, 'Слишком много запросов. Повторите позже.'],
            'invalid_input' => [422, 'Проверьте текст статьи и описание сюжета.'],
            'invalid_response', 'invalid_image' => [502, 'Сервис вернул некорректный результат.'],
            default => [503, 'Сервис ИИ недоступен. Попробуйте ещё раз.'],
        };

        return new JsonResponse(['error' => $reason, 'message' => $message], $status);
    }
}
