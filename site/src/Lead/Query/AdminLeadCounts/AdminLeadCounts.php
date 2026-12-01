<?php

declare(strict_types=1);

namespace App\Lead\Query\AdminLeadCounts;

use App\Lead\ValueObject\LeadStatus;

/**
 * Счётчики вкладок списка обращений.
 */
final readonly class AdminLeadCounts
{
    /**
     * @param array<string, int> $byStatus   число обращений по значению LeadStatus
     * @param int                $due        в работе, контакт сегодня или просрочен
     * @param int                $unnotified неспам без отправленного уведомления
     * @param int                $crmFailed  неспам, не переданный в Битрикс24 из-за ошибки
     */
    public function __construct(
        public array $byStatus,
        public int $total,
        public int $due,
        public int $unnotified = 0,
        public int $crmFailed = 0,
    ) {
    }

    public function of(LeadStatus $status): int
    {
        return $this->byStatus[$status->value] ?? 0;
    }
}
