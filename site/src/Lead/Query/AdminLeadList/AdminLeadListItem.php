<?php

declare(strict_types=1);

namespace App\Lead\Query\AdminLeadList;

use App\Lead\ValueObject\ContactType;
use App\Lead\ValueObject\LeadStatus;
use App\Lead\ValueObject\NextContactDue;
use App\Lead\ValueObject\NormalizedContact;

final class AdminLeadListItem
{
    public readonly bool $needsNotification;
    public readonly ?string $contactHref;
    /** Срочность контакта; заполняет AdminLeadListQuery текущей датой. */
    public ?NextContactDue $contactDue = null;

    public function __construct(
        public readonly int $id,
        public readonly \DateTimeImmutable $createdAt,
        public readonly string $formKey,
        public readonly string $name,
        public readonly string $contact,
        string $contactNormalized,
        ContactType $contactType,
        public readonly LeadStatus $status,
        public readonly ?\DateTimeImmutable $nextContactAt,
        public readonly ?\DateTimeImmutable $notifiedAt,
        public readonly int $version,
    ) {
        $this->needsNotification = $status->needsNotification($notifiedAt);
        $this->contactHref = new NormalizedContact($contactNormalized, $contactType)->href();
    }
}
