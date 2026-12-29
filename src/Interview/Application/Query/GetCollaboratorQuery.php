<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<CollaboratorView>
 */
final readonly class GetCollaboratorQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $id,
    ) {
    }
}
