<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewAccessEventView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<list<InterviewAccessEventView>>
 */
final readonly class ListInterviewAccessEventsQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $interviewId,
    ) {
    }
}
