<?php

declare(strict_types=1);

namespace App\Lead\Query\LeadCard;

use App\Bitrix24\ValueObject\Bitrix24FailureReason;
use App\Lead\ValueObject\ContactType;
use App\Lead\ValueObject\LeadConsent;
use App\Lead\ValueObject\LeadStatus;
use App\Lead\ValueObject\NextContactDue;

/**
 * Карточка обращения для админки: само обращение, заметки и другие обращения
 * с тем же контактом.
 */
final readonly class LeadCard
{
    public bool $needsNotification;
    public ?string $spamReasonLabel;
    /** Неспам с согласием, разрешающим передачу в CRM. */
    public bool $crmAllowed;
    public ?string $crmExportErrorLabel;

    /**
     * @param list<array{question: string, questionLabel: string, answer: string, answerLabel: string}> $answers
     * @param array<string, string>                                                                     $utm
     * @param array<string, mixed>|null                                                                 $firstTouch  первый визит: channel, source, medium, campaign, content, term, landing, referrer, click, ts
     * @param array<string, mixed>|null                                                                 $lastTouch   последний значимый (не прямой) визит, тот же формат
     * @param int|null                                                                                  $daysToLead  полных дней от первого визита до заявки
     * @param list<array{text: string, createdAt: \DateTimeImmutable}>                                  $notes
     * @param list<array{id: int, createdAt: \DateTimeImmutable, status: LeadStatus}>                   $sameContact
     */
    public function __construct(
        public int $id,
        public string $formKey,
        public string $name,
        public string $contact,
        public ContactType $contactType,
        public ?string $task,
        public array $answers,
        public ?string $pageUrl,
        public ?string $referrer,
        public array $utm,
        public ?array $firstTouch,
        public ?array $lastTouch,
        public ?int $visits,
        public ?int $daysToLead,
        public ?string $ymClientId,
        public \DateTimeImmutable $consentAt,
        public string $consentVersion,
        public LeadStatus $status,
        public ?string $spamReason,
        public ?\DateTimeImmutable $nextContactAt,
        public ?\DateTimeImmutable $notifiedAt,
        public ?string $notificationError,
        public \DateTimeImmutable $createdAt,
        public int $version,
        public array $notes,
        public array $sameContact,
        public ?int $crmLeadId = null,
        public ?\DateTimeImmutable $crmExportedAt = null,
        public ?string $crmExportError = null,
        /** Ссылка для связи: tel:, mailto: или t.me; null -- контакт не распознан. */
        public ?string $contactHref = null,
        public ?NextContactDue $contactDue = null,
    ) {
        $this->needsNotification = $status->needsNotification($notifiedAt);
        $this->crmAllowed = LeadStatus::SPAM !== $status && LeadConsent::allowsCrmTransfer($consentVersion);
        $this->crmExportErrorLabel = null === $crmExportError ? null : Bitrix24FailureReason::label($crmExportError);
        $this->spamReasonLabel = match ($spamReason) {
            null => null,
            'honeypot' => 'заполнено скрытое поле',
            'too_fast' => 'форма заполнена быстрее 3 секунд',
            default => 'неизвестная причина',
        };
    }
}
