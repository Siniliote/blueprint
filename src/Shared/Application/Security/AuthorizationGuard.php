<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\ResourceContextInterface;

final readonly class AuthorizationGuard
{
    public function __construct(
        private PermissionDecisionMaker $decisionMaker,
    ) {
    }

    /**
     * @api
     *
     * @throws AccessDeniedException
     */
    public function assertGranted(AuthenticatedSubject $subject, Permission $permission): void
    {
        $decision = $this->decisionMaker->decide($subject, $permission);

        if (!$decision->granted) {
            throw AccessDeniedException::fromDecision($decision);
        }
    }

    /**
     * @api
     *
     * @throws AccessDeniedException
     */
    public function assertGrantedOn(
        AuthenticatedSubject $subject,
        Permission $permission,
        ResourceContextInterface $resource,
    ): void {
        $decision = $this->decisionMaker->decideOn($subject, $permission, $resource);

        if (!$decision->granted) {
            throw AccessDeniedException::fromDecision($decision);
        }
    }
}
