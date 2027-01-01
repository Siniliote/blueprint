<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

interface PermissionNodeProviderInterface
{
    /**
     * @return list<PermissionNodeInterface>
     */
    public function provide(): array;
}
