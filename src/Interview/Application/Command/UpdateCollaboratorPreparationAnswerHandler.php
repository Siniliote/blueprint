<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Interview\Domain\Exception\InterviewEntryNotFoundException;
use App\Interview\Domain\Exception\InterviewNotEditableException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Repository\InterviewQuestionEntryRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\CollaboratorInterviewResourceContext;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class UpdateCollaboratorPreparationAnswerHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewRepository $interviewRepository,
        private InterviewQuestionEntryRepository $entryRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(UpdateCollaboratorPreparationAnswerCommand $command): void
    {
        $scope = $command->actor->scopes->get(CollaboratorAccessScope::class);
        if (null === $scope) {
            throw AccessDeniedException::fromDecision(Decision::deny(axis: DecisionAxis::Scope, reason: 'scope.collaborator_access_missing'));
        }

        $interviewId = InterviewId::fromString($scope->interviewId());

        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Update),
            new CollaboratorInterviewResourceContext($interviewId),
        );

        $interview = $this->interviewRepository->findById($interviewId);
        if (null === $interview) {
            throw InterviewNotFoundException::withId($interviewId);
        }

        if (!$interview->isEditableForCollaboratorPreparation()) {
            throw InterviewNotEditableException::withStatus($interviewId, $interview->status());
        }

        $entryId = InterviewQuestionEntryId::fromString($command->entryId);
        $entry = $this->entryRepository->findByIdAndInterviewId($entryId, $interviewId);
        if (null === $entry) {
            throw InterviewEntryNotFoundException::withId($entryId);
        }

        $entry->updateCollaboratorAnswer($command->answer, $this->clock->now());

        $this->entryRepository->save($entry);
    }
}
