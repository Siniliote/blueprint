<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\QuestionCatalog\Domain\Exception\InvalidThemeIdException;
use App\Shared\Domain\ValueObject\AggregateRootId;

final readonly class ThemeId extends AggregateRootId
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidThemeIdException::fromString($value, $previous);
    }
}
