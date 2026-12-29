<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewLeadView;
use App\Interview\Domain\ValueObject\InterviewId;

interface InterviewLeadFinderInterface
{
    public function findById(InterviewId $id): ?InterviewLeadView;
}
