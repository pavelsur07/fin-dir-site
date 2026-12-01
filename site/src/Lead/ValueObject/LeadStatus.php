<?php

declare(strict_types=1);

namespace App\Lead\ValueObject;

enum LeadStatus: string
{
    case NEW = 'new';
    case IN_PROGRESS = 'in_progress';
    case QUALIFIED = 'qualified';
    case SPAM = 'spam';
    case CLOSED = 'closed';

    public function needsNotification(?\DateTimeImmutable $notifiedAt): bool
    {
        return self::SPAM !== $this && null === $notifiedAt;
    }

    /** С обращением ещё работают: для него имеет смысл запланированный контакт. */
    public function isOpen(): bool
    {
        return \in_array($this, self::open(), true);
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::NEW, self::IN_PROGRESS, self::QUALIFIED];
    }

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'Новое',
            self::IN_PROGRESS => 'В работе',
            self::QUALIFIED => 'Квалифицировано',
            self::SPAM => 'Спам',
            self::CLOSED => 'Закрыто',
        };
    }
}
