<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorInterviewQuestionView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<CollaboratorInterviewQuestionView>
 */
final readonly class GetCollaboratorInterviewEntryQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $entryId,
    ) {
    }
}
