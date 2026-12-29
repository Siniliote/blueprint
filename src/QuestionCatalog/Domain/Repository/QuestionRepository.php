<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Repository;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;

interface QuestionRepository
{
    public function save(Question $question): void;

    public function findById(QuestionId $id): ?Question;
}
