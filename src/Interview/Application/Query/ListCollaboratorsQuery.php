<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<list<CollaboratorView>>
 */
final readonly class ListCollaboratorsQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public ?bool $active = null,
    ) {
    }
}
