<?php

declare(strict_types=1);

namespace App\Lead\Query\AdminLeadCounts;

use App\Lead\Entity\Lead;
use App\Lead\ValueObject\LeadStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Одна агрегирующая выборка: число обращений по статусам, контактов «на сегодня»
 * и обращений, по которым не дошло уведомление или передача в Битрикс24.
 */
final class AdminLeadCountsQuery
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function get(\DateTimeImmutable $now): AdminLeadCounts
    {
        /** @var list<array{status: LeadStatus|string, total: int|string, due: int|string|null, unnotified: int|string|null, crmFailed: int|string|null}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('l.status AS status, COUNT(l.id) AS total')
            ->addSelect('SUM(CASE WHEN l.nextContactAt < :tomorrow AND l.status IN (:open) THEN 1 ELSE 0 END) AS due')
            ->addSelect('SUM(CASE WHEN l.status <> :spam AND l.notifiedAt IS NULL THEN 1 ELSE 0 END) AS unnotified')
            ->addSelect('SUM(CASE WHEN l.status <> :spam AND l.crmExportedAt IS NULL AND l.crmExportError IS NOT NULL THEN 1 ELSE 0 END) AS crmFailed')
            ->from(Lead::class, 'l')
            ->groupBy('l.status')
            ->setParameter('tomorrow', $now->setTime(0, 0)->modify('+1 day'))
            ->setParameter('open', LeadStatus::open())
            ->setParameter('spam', LeadStatus::SPAM)
            ->getQuery()
            ->getArrayResult();

        $byStatus = [];
        $total = 0;
        $due = 0;
        $unnotified = 0;
        $crmFailed = 0;
        foreach ($rows as $row) {
            $status = $row['status'] instanceof LeadStatus ? $row['status']->value : $row['status'];
            $byStatus[$status] = (int) $row['total'];
            $total += (int) $row['total'];
            $due += (int) $row['due'];
            $unnotified += (int) $row['unnotified'];
            $crmFailed += (int) $row['crmFailed'];
        }

        return new AdminLeadCounts($byStatus, $total, $due, $unnotified, $crmFailed);
    }
}
