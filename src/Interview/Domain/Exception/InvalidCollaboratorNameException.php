<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InvalidCollaboratorNameException extends \DomainException
{
    public static function empty(): self
    {
        return new self('Collaborator name cannot be empty.');
    }

    public static function tooLong(int $actualLength, int $maxLength): self
    {
        return new self(sprintf('Collaborator name length (%d) exceeds maximum length of %d characters.', $actualLength, $maxLength));
    }
}
