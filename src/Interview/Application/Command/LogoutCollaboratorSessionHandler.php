<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Security\CollaboratorInterviewResourceContext;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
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
final readonly class LogoutCollaboratorSessionHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewAccessSessionRepository $sessionRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(LogoutCollaboratorSessionCommand $command): void
    {
        $scope = $command->actor->scopes->get(CollaboratorAccessScope::class);
        if (null === $scope) {
            throw AccessDeniedException::fromDecision(Decision::deny(axis: DecisionAxis::Scope, reason: 'scope.collaborator_access_missing'));
        }

        $interviewId = InterviewId::fromString($scope->interviewId());

        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Read),
            new CollaboratorInterviewResourceContext($interviewId),
        );

        $sessionId = InterviewAccessSessionId::fromString($scope->sessionId());
        $session = $this->sessionRepository->findById($sessionId);
        if (null === $session) {
            return;
        }

        $session->revoke($this->clock->now(), 'logout');

        $this->sessionRepository->save($session);
    }
}
