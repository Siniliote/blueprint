<?php

declare(strict_types=1);

namespace App\User\Domain\Security;

use App\Shared\Domain\Security\PermissionNodeInterface;

enum UserPermissionNode: string implements PermissionNodeInterface
{
    case User = 'user';

    public function value(): string
    {
        return $this->value;
    }
}
