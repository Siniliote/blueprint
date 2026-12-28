<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

final class InvalidQuestionLabelException extends \DomainException
{
    public static function empty(): self
    {
        return new self('Question label cannot be empty.');
    }

    public static function tooLong(int $actualLength, int $maxLength): self
    {
        return new self(sprintf('Question label length (%d) exceeds maximum length of %d characters.', $actualLength, $maxLength));
    }
}
