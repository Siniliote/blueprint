<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorInterviewQuestionView;
use App\Interview\Domain\Exception\InterviewEntryNotFoundException;
use App\Interview\Domain\Security\CollaboratorInterviewResourceContext;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class GetCollaboratorInterviewEntryHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private CollaboratorInterviewFinderInterface $finder,
    ) {
    }

    public function __invoke(GetCollaboratorInterviewEntryQuery $query): CollaboratorInterviewQuestionView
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

        $entryId = InterviewQuestionEntryId::fromString($query->entryId);
        $entry = $this->finder->findEntryByIdAndInterviewId($entryId, $interviewId);
        if (null === $entry) {
            throw InterviewEntryNotFoundException::withId($entryId);
        }

        return $entry;
    }
}
