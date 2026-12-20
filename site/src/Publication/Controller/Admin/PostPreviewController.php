<?php

declare(strict_types=1);

namespace App\Publication\Controller\Admin;

use App\Publication\Query\PostEditData\PostEditDataQuery;
use App\Publication\Query\PostImages\PostImagesQuery;
use App\Shared\Adapter\MarkdownRenderer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EDITOR')]
final class PostPreviewController extends AbstractController
{
    #[Route('/admin/posts/{id}/preview', name: 'admin_post_preview', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function __invoke(int $id, PostEditDataQuery $query, PostImagesQuery $images, MarkdownRenderer $markdown): Response
    {
        $post = $query->get($id);

        return $this->render('admin/posts/preview.html.twig', [
            'post' => $post,
            // Тот же рендер, что на сайте: превью совпадает с публичной статьёй.
            'body_html' => $markdown->renderArticle($post->body, imageMap: $images->renderMap($id))->html,
        ]);
    }
}
