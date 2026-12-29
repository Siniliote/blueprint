<?php

declare(strict_types=1);

namespace App\Interview\Domain\Repository;

use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;

interface InterviewAccessSessionRepository
{
    public function save(InterviewAccessSession $session): void;

    public function findById(InterviewAccessSessionId $id): ?InterviewAccessSession;

    /** @api */
    public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccessSession;

    public function revokeAllActiveByAccessId(InterviewAccessId $accessId, \DateTimeImmutable $revokedAt, string $reason): void;
}
