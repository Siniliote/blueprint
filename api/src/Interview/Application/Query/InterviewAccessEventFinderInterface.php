<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewAccessEventView;
use App\Interview\Domain\ValueObject\InterviewId;

interface InterviewAccessEventFinderInterface
{
    /**
     * @return list<InterviewAccessEventView>
     */
    public function findByInterviewId(InterviewId $interviewId): array;
}
