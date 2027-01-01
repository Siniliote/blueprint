<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorInterviewView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<CollaboratorInterviewView>
 */
final readonly class GetCollaboratorInterviewQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
    ) {
    }
}
