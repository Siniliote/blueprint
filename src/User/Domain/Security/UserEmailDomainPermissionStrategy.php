<?php

declare(strict_types=1);

namespace App\User\Domain\Security;

use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionStrategyInterface;
use App\Shared\Domain\Security\ResourceContextInterface;

final readonly class UserEmailDomainPermissionStrategy implements PermissionStrategyInterface
{
    public function supports(?ResourceContextInterface $resource): bool
    {
        return $resource instanceof UserResourceContext;
    }

    public function evaluate(
        AuthenticatedSubject $subject,
        Permission $permission,
        ?ResourceContextInterface $resource,
    ): Decision {
        if (!$resource instanceof UserResourceContext) {
            return Decision::deny(
                axis: DecisionAxis::Scope,
                reason: 'scope.unsupported_resource',
            );
        }

        $scope = $subject->scopes->get(EmailDomainScope::class);
        if (null === $scope) {
            return Decision::grant(
                axis: DecisionAxis::Scope,
                reason: 'scope.email_domain_unrestricted',
                context: ['targetDomain' => $resource->emailDomain],
            );
        }

        if ($scope->allowsDomain($resource->emailDomain)) {
            return Decision::grant(
                axis: DecisionAxis::Scope,
                reason: 'scope.email_domain_matched',
                context: [
                    'allowedDomain' => $scope->domain,
                    'targetDomain' => $resource->emailDomain,
                ],
            );
        }

        return Decision::deny(
            axis: DecisionAxis::Scope,
            reason: 'scope.email_domain_mismatch',
            context: [
                'allowedDomain' => $scope->domain,
                'targetDomain' => $resource->emailDomain,
            ],
        );
    }
}
