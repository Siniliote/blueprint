<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewLeadView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<InterviewLeadView>
 */
final readonly class GetInterviewQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $id,
    ) {
    }
}
