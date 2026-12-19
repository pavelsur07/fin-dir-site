<?php

declare(strict_types=1);

namespace App\Website\Controller;

use App\Publication\Query\PublicPostList\PublicPostListQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AccountingServiceController extends AbstractController
{
    #[Route('/services/buhgalterskie-uslugi', name: 'service_accounting', methods: ['GET'])]
    public function __invoke(PublicPostListQuery $posts): Response
    {
        $response = new Response();
        $response->setPublic();
        $response->setMaxAge(300);

        return $this->render('website/pages/marketing/service_accounting.html.twig', ['articles' => $posts->latestAccountingArticles()], $response);
    }
}
