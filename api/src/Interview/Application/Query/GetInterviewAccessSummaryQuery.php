<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<InterviewAccessSummaryView>
 */
final readonly class GetInterviewAccessSummaryQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $interviewId,
    ) {
    }
}
