<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorView;
use App\Interview\Domain\Exception\CollaboratorNotFoundException;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class GetCollaboratorHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private CollaboratorFinderInterface $collaboratorFinder,
    ) {
    }

    public function __invoke(GetCollaboratorQuery $query): CollaboratorView
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(InterviewPermissionNode::Collaborator, Action::Read),
            new InterviewResourceContext(),
        );

        $collaboratorId = CollaboratorId::fromString($query->id);
        $collaborator = $this->collaboratorFinder->findById($collaboratorId);

        if (null === $collaborator) {
            throw CollaboratorNotFoundException::withId($collaboratorId);
        }

        return $collaborator;
    }
}
