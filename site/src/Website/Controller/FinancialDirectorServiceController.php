<?php

declare(strict_types=1);

namespace App\Website\Controller;

use App\Publication\Query\PublicPostList\PublicPostListQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FinancialDirectorServiceController extends AbstractController
{
    #[Route('/services/finansovyy-direktor-na-autsorsinge', name: 'service_financial_director', methods: ['GET'])]
    public function __invoke(PublicPostListQuery $posts): Response
    {
        // Публичная страница кешируется: сессии нет, персонализации нет.
        $response = new Response();
        $response->setPublic();
        $response->setMaxAge(300);

        return $this->render('website/pages/marketing/service_financial_director.html.twig', [
            'articles' => $posts->latest(3),
        ], $response);
    }
}
