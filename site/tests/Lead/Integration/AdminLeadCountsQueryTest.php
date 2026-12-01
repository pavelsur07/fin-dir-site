<?php

declare(strict_types=1);

namespace App\Tests\Lead\Integration;

use App\Lead\Entity\Lead;
use App\Lead\Query\AdminLeadCounts\AdminLeadCountsQuery;
use App\Lead\ValueObject\LeadStatus;
use App\Tests\Lead\Builder\LeadBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

final class AdminLeadCountsQueryTest extends KernelTestCase
{
    public function testCountsByStatusAndContactsDueToday(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        foreach ([
            self::lead('1', '2026-10-09'),                          // просрочен
            self::lead('2', '2026-10-10', LeadStatus::IN_PROGRESS), // сегодня
            self::lead('3', '2026-10-11'),                          // завтра -- не считается
            self::lead('4', null),
            self::lead('5', '2026-10-01', LeadStatus::CLOSED),      // закрыто -- не считается
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000006')->spam()->build(),
        ] as $lead) {
            $entityManager->persist($lead);
        }
        $entityManager->flush();

        $counts = new AdminLeadCountsQuery($entityManager, new MockClock('2026-10-10 23:59:00'))->get();

        self::assertSame(6, $counts->total);
        self::assertSame(2, $counts->due);
        self::assertSame(3, $counts->of(LeadStatus::NEW));
        self::assertSame(1, $counts->of(LeadStatus::IN_PROGRESS));
        self::assertSame(1, $counts->of(LeadStatus::CLOSED));
        self::assertSame(1, $counts->of(LeadStatus::SPAM));
        self::assertSame(0, $counts->of(LeadStatus::QUALIFIED));
    }

    private static function lead(string $id, ?string $nextContactAt, LeadStatus $status = LeadStatus::NEW): Lead
    {
        $lead = LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-00000000000'.$id)->build();
        $now = new \DateTimeImmutable('2026-10-01');
        $lead->changeStatus($status, $now);
        $lead->scheduleNextContact(null === $nextContactAt ? null : new \DateTimeImmutable($nextContactAt), $now);

        return $lead;
    }
}
