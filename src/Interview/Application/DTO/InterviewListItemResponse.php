<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\Entity\Interview;

/** @api */
final readonly class InterviewListItemResponse
{
    public function __construct(
        public string $id,
        public string $collaboratorId,
        public string $collaboratorName,
        public string $collaboratorProfile,
        public string $period,
        public string $status,
        public string $accessStatus,
        public ?string $lastCollaboratorAccessedAt,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(Interview $interview, InterviewListMetadata $metadata): self
    {
        $utc = new \DateTimeZone('UTC');
        $lastAccessedAt = $interview->lastCollaboratorAccessedAt();

        return new self(
            id: $interview->id()->toString(),
            collaboratorId: $metadata->collaboratorId,
            collaboratorName: $metadata->collaboratorName,
            collaboratorProfile: $interview->collaboratorProfile()->value,
            period: $interview->period()->toString(),
            status: $interview->status()->value,
            accessStatus: $metadata->accessStatus->value,
            lastCollaboratorAccessedAt: null !== $lastAccessedAt
                ? $lastAccessedAt->setTimezone($utc)->format(\DateTimeInterface::ATOM)
                : null,
            createdAt: $interview->createdAt()->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            updatedAt: $interview->updatedAt()->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
