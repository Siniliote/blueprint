<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

final readonly class RbacPermissionStrategy implements PermissionStrategyInterface
{
    public function supports(?ResourceContextInterface $resource): bool
    {
        return true;
    }

    public function evaluate(
        AuthenticatedSubject $subject,
        Permission $permission,
        ?ResourceContextInterface $resource,
    ): Decision {
        if ($subject->permissions->has($permission)) {
            return Decision::grant(
                axis: DecisionAxis::Rbac,
                reason: 'rbac.permission_granted',
                context: ['permission' => $permission->key()],
            );
        }

        return Decision::deny(
            axis: DecisionAxis::Rbac,
            reason: 'rbac.permission_missing',
            context: ['permission' => $permission->key()],
        );
    }
}
