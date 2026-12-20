<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Documentation\Query\AdminDocQuery;
use App\Lead\Query\AdminLeadCounts\AdminLeadCountsQuery;
use App\Lead\Query\AdminLeadList\AdminLeadListQuery;
use App\Lead\Service\LeadCrmExporter;
use App\Lead\Service\LeadNotificationSender;
use App\Lead\ValueObject\LeadStatus;
use App\Publication\Query\AdminPostCounts\AdminPostCountsQuery;
use App\Publication\ValueObject\PostStatus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Панель «Сегодня»: что требует действия. Каждый модуль отдаёт свои цифры
 * через собственный Query; панель только собирает их и ничего не меняет.
 * Данные обращений (имена, счётчики, сбои доставки) получает только администратор.
 */
final class DashboardController extends AbstractController
{
    private const int LATEST_LEADS = 5;

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    #[IsGranted('ROLE_EDITOR')]
    public function __invoke(
        AdminLeadCountsQuery $leadCounts,
        AdminLeadListQuery $leads,
        AdminPostCountsQuery $postCounts,
        AdminDocQuery $docs,
        LeadNotificationSender $notifications,
        LeadCrmExporter $crm,
        ClockInterface $clock,
    ): Response {
        $drafts = [
            'draft_posts' => $postCounts->get()->of(PostStatus::DRAFT),
            'draft_docs' => $docs->draftCount(),
        ];
        if (!$this->isGranted('ROLE_ADMIN')) {
            return $this->render('admin/dashboard.html.twig', $drafts);
        }

        $now = $clock->now();
        $counts = $leadCounts->get($now);

        return $this->render('admin/dashboard.html.twig', $drafts + [
            'new_leads' => $counts->of(LeadStatus::NEW),
            'due_leads' => $counts->due,
            // Сбой доставки показываем, только если канал включён: иначе это не ошибка, а настройка.
            'unnotified_leads' => $notifications->isEnabled() ? $counts->unnotified : null,
            'crm_failed_leads' => $crm->isEnabled() ? $counts->crmFailed : null,
            'latest_leads' => $leads->latest(self::LATEST_LEADS, $now),
        ]);
    }
}
