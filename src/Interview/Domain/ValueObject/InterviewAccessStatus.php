<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum InterviewAccessStatus: string
{
    use EnumValuesTrait;

    case INACTIVE = 'INACTIVE';
    case ACTIVE = 'ACTIVE';
    case REVOKED = 'REVOKED';
    case EXPIRED = 'EXPIRED';
}
