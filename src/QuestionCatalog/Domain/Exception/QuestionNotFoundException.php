<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

use App\QuestionCatalog\Domain\ValueObject\QuestionId;

final class QuestionNotFoundException extends \DomainException
{
    public static function withId(QuestionId $id): self
    {
        return new self(sprintf('Question "%s" not found.', $id->toString()));
    }
}
