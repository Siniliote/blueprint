<?php

declare(strict_types=1);

namespace App\Interview\Domain\Repository;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\ValueObject\CollaboratorId;

interface CollaboratorRepository
{
    public function save(Collaborator $collaborator): void;

    public function findById(CollaboratorId $id): ?Collaborator;

    public function existsByNormalizedName(string $normalizedName): bool;
}
