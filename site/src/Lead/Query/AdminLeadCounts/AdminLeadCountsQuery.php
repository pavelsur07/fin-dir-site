<?php

declare(strict_types=1);

namespace App\Lead\Query\AdminLeadCounts;

use App\Lead\Entity\Lead;
use App\Lead\ValueObject\LeadStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Одна агрегирующая выборка: число обращений по статусам и число контактов «на сегодня».
 */
final class AdminLeadCountsQuery
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function get(): AdminLeadCounts
    {
        /** @var list<array{status: LeadStatus|string, total: int|string, due: int|string|null}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('l.status AS status, COUNT(l.id) AS total')
            ->addSelect('SUM(CASE WHEN l.nextContactAt < :tomorrow AND l.status IN (:open) THEN 1 ELSE 0 END) AS due')
            ->from(Lead::class, 'l')
            ->groupBy('l.status')
            ->setParameter('tomorrow', $this->clock->now()->setTime(0, 0)->modify('+1 day'))
            ->setParameter('open', LeadStatus::open())
            ->getQuery()
            ->getArrayResult();

        $byStatus = [];
        $total = 0;
        $due = 0;
        foreach ($rows as $row) {
            $status = $row['status'] instanceof LeadStatus ? $row['status']->value : $row['status'];
            $byStatus[$status] = (int) $row['total'];
            $total += (int) $row['total'];
            $due += (int) $row['due'];
        }

        return new AdminLeadCounts($byStatus, $total, $due);
    }
}
