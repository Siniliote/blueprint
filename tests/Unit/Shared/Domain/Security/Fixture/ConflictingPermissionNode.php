<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security\Fixture;

use App\Shared\Domain\Security\PermissionNodeInterface;

enum ConflictingPermissionNode: string implements PermissionNodeInterface
{
    case OrderDuplicate = 'order';

    public function value(): string
    {
        return $this->value;
    }
}
