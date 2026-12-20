<?php

declare(strict_types=1);

namespace App\Publication\Controller\Admin;

use App\Shared\Adapter\MarkdownRenderer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Предпросмотр текста статьи без сохранения: редактор присылает текущий Markdown,
 * в ответ -- HTML-фрагмент тем же рендером, что на сайте. Ничего не пишет в базу.
 */
#[IsGranted('ROLE_EDITOR')]
final class PostDraftPreviewController extends AbstractController
{
    /** Тот же предел, что у поля «Текст» (PostInput). */
    private const int BODY_MAX_LENGTH = 100000;

    #[Route('/admin/posts/preview-draft', name: 'admin_post_preview_draft', methods: ['POST'])]
    public function __invoke(Request $request, MarkdownRenderer $markdown): Response
    {
        $payload = $request->getPayload();
        if (!$this->isCsrfTokenValid('post-preview', $payload->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $body = $payload->getString('body');
        if (mb_strlen($body) > self::BODY_MAX_LENGTH) {
            return new Response('Текст длиннее 100 000 символов.', Response::HTTP_UNPROCESSABLE_ENTITY, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $response = $this->render('admin/posts/_draft_preview.html.twig', [
            'body_html' => $markdown->renderArticle($body)->html,
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
