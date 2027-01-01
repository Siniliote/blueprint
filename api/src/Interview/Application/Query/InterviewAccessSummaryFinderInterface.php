<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Interview\Domain\ValueObject\InterviewId;

interface InterviewAccessSummaryFinderInterface
{
    public function findByInterviewId(InterviewId $interviewId): ?InterviewAccessSummaryView;
}
