<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum InterviewAccessEventType: string
{
    use EnumValuesTrait;

    case ACCESS_GENERATED = 'ACCESS_GENERATED';
    case ACCESS_REGENERATED = 'ACCESS_REGENERATED';
    case PASSWORD_RESET = 'PASSWORD_RESET';
    case ACCESS_REVOKED = 'ACCESS_REVOKED';
    case ACCESS_AUTH_SUCCEEDED = 'ACCESS_AUTH_SUCCEEDED';
    case ACCESS_AUTH_FAILED = 'ACCESS_AUTH_FAILED';
    case ACCESS_AUTH_BLOCKED = 'ACCESS_AUTH_BLOCKED';
}
