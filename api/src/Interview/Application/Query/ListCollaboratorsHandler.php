<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorView;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class ListCollaboratorsHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private CollaboratorFinderInterface $collaboratorFinder,
    ) {
    }

    /**
     * @return list<CollaboratorView>
     */
    public function __invoke(ListCollaboratorsQuery $query): array
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(InterviewPermissionNode::Collaborator, Action::Read),
            new InterviewResourceContext(),
        );

        return $this->collaboratorFinder->findAll($query->active);
    }
}
