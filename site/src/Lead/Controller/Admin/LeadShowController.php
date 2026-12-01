<?php

declare(strict_types=1);

namespace App\Lead\Controller\Admin;

use App\Lead\Query\LeadCard\LeadCardQuery;
use App\Lead\Service\LeadCrmExporter;
use App\Lead\Service\LeadNotificationSender;
use App\Lead\ValueObject\LeadErasureReason;
use App\Lead\ValueObject\LeadFormCatalog;
use App\Lead\ValueObject\LeadStatus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class LeadShowController extends AbstractController
{
    #[Route('/admin/leads/{id}', name: 'admin_lead_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function __invoke(int $id, Request $request, LeadCardQuery $query, LeadNotificationSender $notifications, LeadCrmExporter $crm, ClockInterface $clock): Response
    {
        return $this->render('admin/leads/show.html.twig', [
            'lead' => $query->get($id, $clock->now()),
            'statuses' => LeadStatus::cases(),
            'erasure_reasons' => LeadErasureReason::manual(),
            'forms' => LeadFormCatalog::all(),
            'notifications_enabled' => $notifications->isEnabled(),
            'crm_enabled' => $crm->isEnabled(),
            // «← К списку» возвращает к тем же фильтрам, с которых открыли карточку.
            'list_url' => LeadListReturnUrl::accept($request->query->getString('back')) ?? $this->generateUrl('admin_lead_list'),
        ]);
    }
}
