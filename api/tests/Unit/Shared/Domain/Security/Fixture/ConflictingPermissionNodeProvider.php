<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security\Fixture;

use App\Shared\Domain\Security\PermissionNodeProviderInterface;

final readonly class ConflictingPermissionNodeProvider implements PermissionNodeProviderInterface
{
    public function provide(): array
    {
        return ConflictingPermissionNode::cases();
    }
}
