<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security\Fixture;

use App\Shared\Domain\Security\PermissionNodeInterface;
use App\Shared\Domain\Security\PermissionNodeProviderInterface;

final readonly class ParameterizedPermissionNodeProvider implements PermissionNodeProviderInterface
{
    public function __construct(
        private string $unusedDependency,
    ) {
    }

    /**
     * @return list<PermissionNodeInterface>
     */
    public function provide(): array
    {
        return '' !== $this->unusedDependency ? TestPermissionNode::cases() : [];
    }
}
