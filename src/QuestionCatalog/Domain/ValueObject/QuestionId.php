<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\QuestionCatalog\Domain\Exception\InvalidQuestionIdException;
use App\Shared\Domain\ValueObject\AggregateRootId;

final readonly class QuestionId extends AggregateRootId
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidQuestionIdException::fromString($value, $previous);
    }
}
