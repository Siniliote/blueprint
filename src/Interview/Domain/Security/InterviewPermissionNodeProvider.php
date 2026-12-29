<?php

declare(strict_types=1);

namespace App\Interview\Domain\Security;

use App\Shared\Domain\Security\PermissionNodeInterface;
use App\Shared\Domain\Security\PermissionNodeProviderInterface;

final readonly class InterviewPermissionNodeProvider implements PermissionNodeProviderInterface
{
    /**
     * @return list<PermissionNodeInterface>
     */
    public function provide(): array
    {
        return InterviewPermissionNode::cases();
    }
}
