<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Security;

use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionStrategyInterface;
use App\Shared\Domain\Security\ResourceContextInterface;

final readonly class LeadAccessPermissionStrategy implements PermissionStrategyInterface
{
    public function supports(?ResourceContextInterface $resource): bool
    {
        return $resource instanceof QuestionCatalogResourceContext;
    }

    public function evaluate(
        AuthenticatedSubject $subject,
        Permission $permission,
        ?ResourceContextInterface $resource,
    ): Decision {
        if (!$resource instanceof QuestionCatalogResourceContext) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.unsupported_resource',
            );
        }

        $scope = $subject->scopes->get(ActorRoleScope::class);
        if (null === $scope) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.actor_role_missing',
                context: ['permission' => $permission->key()],
            );
        }

        if (!$scope->isLead()) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.actor_role_not_lead',
                context: [
                    'permission' => $permission->key(),
                    'role' => $scope->role()->value,
                ],
            );
        }

        return Decision::grant(
            axis: DecisionAxis::Scope,
            reason: 'scope.actor_role_lead_granted',
            context: [
                'permission' => $permission->key(),
                'role' => $scope->role()->value,
            ],
        );
    }
}
