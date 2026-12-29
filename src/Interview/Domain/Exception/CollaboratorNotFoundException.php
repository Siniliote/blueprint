<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\CollaboratorId;

final class CollaboratorNotFoundException extends \DomainException
{
    public static function withId(CollaboratorId $id): self
    {
        return new self(sprintf('Collaborator "%s" not found.', $id->toString()));
    }
}
