<?php

declare(strict_types=1);

namespace App\Interview\Domain\Security;

use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Domain\Security\ResourceContextInterface;

final readonly class CollaboratorInterviewResourceContext implements ResourceContextInterface
{
    public function __construct(
        public InterviewId $interviewId,
    ) {
    }
}
