<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Id;

use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;

final readonly class SymfonyInterviewIdGenerator implements InterviewIdGenerator
{
    public function nextCollaboratorId(): CollaboratorId
    {
        return CollaboratorId::generate();
    }

    public function nextInterviewId(): InterviewId
    {
        return InterviewId::generate();
    }

    public function nextQuestionEntryId(): InterviewQuestionEntryId
    {
        return InterviewQuestionEntryId::generate();
    }

    public function nextAccessId(): InterviewAccessId
    {
        return InterviewAccessId::generate();
    }

    public function nextAccessEventId(): InterviewAccessEventId
    {
        return InterviewAccessEventId::generate();
    }

    public function nextAccessSessionId(): InterviewAccessSessionId
    {
        return InterviewAccessSessionId::generate();
    }
}
