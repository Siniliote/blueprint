<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security\Fixture;

use App\Shared\Domain\Security\PermissionNodeInterface;

enum ExtraPermissionNode: string implements PermissionNodeInterface
{
    case Report = 'report';

    public function value(): string
    {
        return $this->value;
    }
}
