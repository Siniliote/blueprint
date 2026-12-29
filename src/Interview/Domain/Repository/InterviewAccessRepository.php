<?php

declare(strict_types=1);

namespace App\Interview\Domain\Repository;

use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\InterviewId;

interface InterviewAccessRepository
{
    public function save(InterviewAccess $access): void;

    public function findByInterviewId(InterviewId $interviewId): ?InterviewAccess;

    /** @api */
    public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccess;
}
