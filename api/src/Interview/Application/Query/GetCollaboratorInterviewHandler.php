<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorInterviewView;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Security\CollaboratorInterviewResourceContext;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class GetCollaboratorInterviewHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private CollaboratorInterviewFinderInterface $finder,
    ) {
    }

    public function __invoke(GetCollaboratorInterviewQuery $query): CollaboratorInterviewView
    {
        $scope = $query->actor->scopes->get(CollaboratorAccessScope::class);
        if (null === $scope) {
            throw AccessDeniedException::fromDecision(Decision::deny(axis: DecisionAxis::Scope, reason: 'scope.collaborator_access_missing'));
        }

        $interviewId = InterviewId::fromString($scope->interviewId());

        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Read),
            new CollaboratorInterviewResourceContext($interviewId),
        );

        $view = $this->finder->findByInterviewId($interviewId);
        if (null === $view) {
            throw InterviewNotFoundException::withId($interviewId);
        }

        return $view;
    }
}
