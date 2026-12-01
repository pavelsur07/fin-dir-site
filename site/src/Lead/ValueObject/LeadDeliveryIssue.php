<?php

declare(strict_types=1);

namespace App\Lead\ValueObject;

/**
 * Что не дошло по обращению: уведомление в Telegram или лид в Битрикс24.
 * Спам не уведомляет и в CRM не уходит, поэтому проблемой не считается.
 */
enum LeadDeliveryIssue: string
{
    case NOTIFICATION = 'notification';
    case CRM = 'crm';

    public function label(): string
    {
        return match ($this) {
            self::NOTIFICATION => 'уведомление не отправлено',
            self::CRM => 'не передано в Битрикс24 из-за ошибки',
        };
    }
}
