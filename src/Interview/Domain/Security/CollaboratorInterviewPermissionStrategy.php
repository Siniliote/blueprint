<?php

declare(strict_types=1);

namespace App\Interview\Domain\Security;

use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionStrategyInterface;
use App\Shared\Domain\Security\ResourceContextInterface;

final readonly class CollaboratorInterviewPermissionStrategy implements PermissionStrategyInterface
{
    public function supports(?ResourceContextInterface $resource): bool
    {
        return $resource instanceof CollaboratorInterviewResourceContext;
    }

    public function evaluate(
        AuthenticatedSubject $subject,
        Permission $permission,
        ?ResourceContextInterface $resource,
    ): Decision {
        if (!$resource instanceof CollaboratorInterviewResourceContext) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.unsupported_resource',
            );
        }

        $actorRoleScope = $subject->scopes->get(ActorRoleScope::class);
        if (null === $actorRoleScope) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.actor_role_missing',
                context: ['permission' => $permission->key()],
            );
        }

        if (ActorRole::COLLABORATOR !== $actorRoleScope->role()) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.actor_role_not_collaborator',
                context: [
                    'permission' => $permission->key(),
                    'role' => $actorRoleScope->role()->value,
                ],
            );
        }

        $collaboratorScope = $subject->scopes->get(CollaboratorAccessScope::class);
        if (null === $collaboratorScope) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.collaborator_access_missing',
                context: ['permission' => $permission->key()],
            );
        }

        $requestedInterviewId = $resource->interviewId->toString();
        if ($collaboratorScope->interviewId() !== $requestedInterviewId) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.collaborator_interview_mismatch',
                context: [
                    'permission' => $permission->key(),
                    'requestedInterviewId' => $requestedInterviewId,
                    'scopedInterviewId' => $collaboratorScope->interviewId(),
                ],
            );
        }

        return Decision::grant(
            axis: DecisionAxis::Scope,
            reason: 'scope.collaborator_interview_granted',
            context: [
                'permission' => $permission->key(),
                'interviewId' => $requestedInterviewId,
                'sessionId' => $collaboratorScope->sessionId(),
            ],
        );
    }
}
