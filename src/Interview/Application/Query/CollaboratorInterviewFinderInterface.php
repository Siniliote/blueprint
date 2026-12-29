<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\CollaboratorInterviewQuestionView;
use App\Interview\Application\DTO\CollaboratorInterviewView;
use App\Interview\Application\DTO\UnlockedSessionMetadataView;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;

interface CollaboratorInterviewFinderInterface
{
    public function findByInterviewId(InterviewId $interviewId): ?CollaboratorInterviewView;

    public function findEntryByIdAndInterviewId(
        InterviewQuestionEntryId $entryId,
        InterviewId $interviewId,
    ): ?CollaboratorInterviewQuestionView;

    public function findSessionMetadataById(InterviewAccessSessionId $sessionId): ?UnlockedSessionMetadataView;
}
