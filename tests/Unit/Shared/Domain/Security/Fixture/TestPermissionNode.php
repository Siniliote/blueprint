<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security\Fixture;

use App\Shared\Domain\Security\PermissionNodeInterface;

enum TestPermissionNode: string implements PermissionNodeInterface
{
    case Order = 'order';
    case Invoice = 'invoice';

    public function value(): string
    {
        return $this->value;
    }
}
