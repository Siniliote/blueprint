<?php

declare(strict_types=1);

namespace App\Shared\UserInterface\Security\Attribute;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionNodeInterface;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class RequirePermission
{
    public function __construct(
        public PermissionNodeInterface $node,
        public Action $action,
    ) {
    }

    public function toPermission(): Permission
    {
        return new Permission($this->node, $this->action);
    }
}
