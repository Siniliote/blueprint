<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

enum Action: string
{
    case Create = 'create';
    case Read = 'read';
    case Update = 'update';
    case Delete = 'delete';
}
