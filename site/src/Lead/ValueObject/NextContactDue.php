<?php

declare(strict_types=1);

namespace App\Lead\ValueObject;

/**
 * Срочность запланированного контакта: только для обращений, с которыми ещё работают.
 * Закрытые обращения и спам не бывают просроченными, даже если дата в прошлом.
 */
enum NextContactDue: string
{
    case OVERDUE = 'overdue';
    case TODAY = 'today';

    public static function of(?\DateTimeImmutable $nextContactAt, LeadStatus $status, \DateTimeImmutable $now): ?self
    {
        if (null === $nextContactAt || !$status->isOpen()) {
            return null;
        }

        $today = $now->setTime(0, 0);
        if ($nextContactAt < $today) {
            return self::OVERDUE;
        }

        return $nextContactAt < $today->modify('+1 day') ? self::TODAY : null;
    }

    public function label(): string
    {
        return match ($this) {
            self::OVERDUE => 'просрочен',
            self::TODAY => 'сегодня',
        };
    }
}
