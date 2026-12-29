<?php

declare(strict_types=1);

namespace App\Interview\Domain\Listing;

use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewStatus;

final readonly class InterviewSearchCriteria
{
    public function __construct(
        public ?CollaboratorId $collaboratorId = null,
        public ?CollaboratorProfile $profile = null,
        public ?string $period = null,
        public ?InterviewStatus $status = null,
        public ?InterviewAccessStatus $accessStatus = null,
        public bool $leadAccess = false,
    ) {
    }
}
