<?php

declare(strict_types=1);

namespace App\Interview\Domain\Service;

use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;

interface InterviewIdGenerator
{
    /** @api */
    public function nextCollaboratorId(): CollaboratorId;

    /** @api */
    public function nextInterviewId(): InterviewId;

    public function nextQuestionEntryId(): InterviewQuestionEntryId;

    /** @api */
    public function nextAccessId(): InterviewAccessId;

    /** @api */
    public function nextAccessEventId(): InterviewAccessEventId;

    /** @api */
    public function nextAccessSessionId(): InterviewAccessSessionId;
}
