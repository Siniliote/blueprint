<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum ActorRole: string
{
    use EnumValuesTrait;

    case LEAD = 'LEAD';
    case COLLABORATOR = 'COLLABORATOR';
    case CTO = 'CTO';
}
