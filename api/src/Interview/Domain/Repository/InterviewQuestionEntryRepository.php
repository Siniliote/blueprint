<?php

declare(strict_types=1);

namespace App\Interview\Domain\Repository;

use App\Interview\Domain\Entity\InterviewQuestionEntry;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;

interface InterviewQuestionEntryRepository
{
    public function save(InterviewQuestionEntry $entry): void;

    public function findByIdAndInterviewId(InterviewQuestionEntryId $entryId, InterviewId $interviewId): ?InterviewQuestionEntry;
}
