<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

interface PermissionStrategyInterface
{
    public function supports(?ResourceContextInterface $resource): bool;

    public function evaluate(
        AuthenticatedSubject $subject,
        Permission $permission,
        ?ResourceContextInterface $resource,
    ): Decision;
}
