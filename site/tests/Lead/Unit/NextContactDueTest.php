<?php

declare(strict_types=1);

namespace App\Tests\Lead\Unit;

use App\Lead\ValueObject\LeadStatus;
use App\Lead\ValueObject\NextContactDue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NextContactDueTest extends TestCase
{
    private const string NOW = '2026-10-10 15:30:00';

    /**
     * @return iterable<string, array{?string, LeadStatus, ?NextContactDue}>
     */
    public static function cases(): iterable
    {
        yield 'не запланирован' => [null, LeadStatus::NEW, null];
        yield 'вчера -- просрочен' => ['2026-10-09', LeadStatus::IN_PROGRESS, NextContactDue::OVERDUE];
        yield 'сегодня в полночь -- сегодня' => ['2026-10-10', LeadStatus::NEW, NextContactDue::TODAY];
        yield 'завтра -- не срочно' => ['2026-10-11', LeadStatus::QUALIFIED, null];
        yield 'закрыто -- не просрочено' => ['2026-10-01', LeadStatus::CLOSED, null];
        yield 'спам -- не просрочен' => ['2026-10-10', LeadStatus::SPAM, null];
    }

    #[DataProvider('cases')]
    public function testDue(?string $nextContactAt, LeadStatus $status, ?NextContactDue $expected): void
    {
        $at = null === $nextContactAt ? null : new \DateTimeImmutable($nextContactAt);

        self::assertSame($expected, NextContactDue::of($at, $status, new \DateTimeImmutable(self::NOW)));
    }
}
