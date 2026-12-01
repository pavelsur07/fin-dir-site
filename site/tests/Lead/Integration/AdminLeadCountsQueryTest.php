<?php

declare(strict_types=1);

namespace App\Tests\Lead\Integration;

use App\Lead\Entity\Lead;
use App\Lead\Query\AdminLeadCounts\AdminLeadCountsQuery;
use App\Lead\ValueObject\LeadStatus;
use App\Tests\Lead\Builder\LeadBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AdminLeadCountsQueryTest extends KernelTestCase
{
    public function testCountsByStatusAndContactsDueToday(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $notified = self::lead('1', '2026-10-09');                 // просрочен, уведомление ушло
        $notified->markNotified(new \DateTimeImmutable('2026-10-01'));
        $crmFailed = self::lead('3', '2026-10-11');                // завтра -- не считается; сбой CRM
        $crmFailed->markCrmExportFailed('timeout');
        $spam = LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000006')->spam()->build();
        $spam->markCrmExportFailed('timeout');                     // спам -- не проблема доставки

        foreach ([
            $notified,
            self::lead('2', '2026-10-10', LeadStatus::IN_PROGRESS), // сегодня
            $crmFailed,
            self::lead('4', null),
            self::lead('5', '2026-10-01', LeadStatus::CLOSED),      // закрыто -- не считается
            $spam,
        ] as $lead) {
            $entityManager->persist($lead);
        }
        $entityManager->flush();

        $counts = self::getContainer()->get(AdminLeadCountsQuery::class)->get(new \DateTimeImmutable('2026-10-10 23:59:00'));

        self::assertSame(6, $counts->total);
        self::assertSame(2, $counts->due);
        self::assertSame(3, $counts->of(LeadStatus::NEW));
        self::assertSame(1, $counts->of(LeadStatus::IN_PROGRESS));
        self::assertSame(1, $counts->of(LeadStatus::CLOSED));
        self::assertSame(1, $counts->of(LeadStatus::SPAM));
        self::assertSame(0, $counts->of(LeadStatus::QUALIFIED));
        self::assertSame(4, $counts->unnotified);
        self::assertSame(1, $counts->crmFailed);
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
