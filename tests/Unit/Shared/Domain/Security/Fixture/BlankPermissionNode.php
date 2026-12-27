<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security\Fixture;

use App\Shared\Domain\Security\PermissionNodeInterface;

enum BlankPermissionNode: string implements PermissionNodeInterface
{
    case Blank = '   ';

    public function value(): string
    {
        return $this->value;
    }
}
