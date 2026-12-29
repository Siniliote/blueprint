<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorView;
use App\Interview\Domain\ValueObject\CollaboratorId;

interface CollaboratorFinderInterface
{
    public function findById(CollaboratorId $id): ?CollaboratorView;

    /**
     * @return list<CollaboratorView>
     */
    public function findAll(?bool $active = null): array;
}
