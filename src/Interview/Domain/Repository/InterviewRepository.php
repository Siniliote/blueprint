<?php

declare(strict_types=1);

namespace App\Interview\Domain\Repository;

use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\InterviewId;

interface InterviewRepository
{
    public function save(Interview $interview): void;

    public function findById(InterviewId $id): ?Interview;

    public function existsByCollaboratorAndNormalizedPeriod(CollaboratorId $collaboratorId, string $normalizedPeriod): bool;
}
