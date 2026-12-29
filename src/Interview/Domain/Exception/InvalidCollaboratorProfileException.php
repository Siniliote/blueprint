<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InvalidCollaboratorProfileException extends \DomainException
{
    public static function fromString(string $value): self
    {
        return new self(sprintf('Invalid collaborator profile "%s". Expected "BACK" or "FRONT".', $value));
    }
}
