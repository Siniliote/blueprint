<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionView;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;

interface QuestionFinderInterface
{
    public function findById(QuestionId $id): ?QuestionView;
}
