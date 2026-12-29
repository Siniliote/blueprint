<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\CollaboratorName;

final class CollaboratorNameAlreadyExistsException extends \DomainException
{
    public static function withName(CollaboratorName $name): self
    {
        return new self(sprintf('A collaborator with name "%s" already exists.', $name->toString()));
    }
}
