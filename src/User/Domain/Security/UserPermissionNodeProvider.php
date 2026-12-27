<?php

declare(strict_types=1);

namespace App\User\Domain\Security;

use App\Shared\Domain\Security\PermissionNodeInterface;
use App\Shared\Domain\Security\PermissionNodeProviderInterface;

final readonly class UserPermissionNodeProvider implements PermissionNodeProviderInterface
{
    /**
     * @return list<PermissionNodeInterface>
     */
    public function provide(): array
    {
        return UserPermissionNode::cases();
    }
}
