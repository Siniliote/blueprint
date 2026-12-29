<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\InterviewAccessStatus;

/** @api */
final readonly class InterviewListMetadata
{
    public function __construct(
        public string $collaboratorId,
        public string $collaboratorName,
        public InterviewAccessStatus $accessStatus,
    ) {
    }
}
