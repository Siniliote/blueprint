<?php

declare(strict_types=1);

namespace App\Interview\Domain\Entity;

use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'interview_access_events')]
#[ORM\Index(name: 'idx_interview_access_events_interview_occurred', columns: ['interview_id', 'occurred_at'])]
class InterviewAccessEvent
{
    #[ORM\Id]
    #[ORM\Column(type: 'interview_access_event_id')]
    private InterviewAccessEventId $id;

    #[ORM\Column(name: 'interview_id', type: 'interview_id', nullable: true)]
    private ?InterviewId $interviewId;

    #[ORM\Column(name: 'event_type', type: 'string', length: 48, enumType: InterviewAccessEventType::class)]
    private InterviewAccessEventType $eventType;

    #[ORM\Column(name: 'occurred_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(name: 'actor_identifier', type: 'string', length: 180, nullable: true)]
    private ?string $actorIdentifier;

    #[ORM\Column(name: 'actor_role', type: 'string', length: 32, nullable: true)]
    private ?string $actorRole;

    /** @var array<string, scalar|null> */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $metadata;

    /**
     * @param array<string, scalar|null> $metadata
     */
    private function __construct(
        InterviewAccessEventId $id,
        ?InterviewId $interviewId,
        InterviewAccessEventType $eventType,
        \DateTimeImmutable $occurredAt,
        ?string $actorIdentifier,
        ?string $actorRole,
        array $metadata,
    ) {
        $this->id = $id;
        $this->interviewId = $interviewId;
        $this->eventType = $eventType;
        $this->occurredAt = $occurredAt;
        $this->actorIdentifier = $actorIdentifier;
        $this->actorRole = $actorRole;
        $this->metadata = $metadata;
    }

    /**
     * @api
     *
     * @param array<string, scalar|null> $metadata
     */
    public static function record(
        InterviewAccessEventId $id,
        ?InterviewId $interviewId,
        InterviewAccessEventType $eventType,
        \DateTimeImmutable $occurredAt,
        ?string $actorIdentifier,
        ?string $actorRole,
        array $metadata = [],
    ): self {
        return new self(
            id: $id,
            interviewId: $interviewId,
            eventType: $eventType,
            occurredAt: $occurredAt,
            actorIdentifier: $actorIdentifier,
            actorRole: $actorRole,
            metadata: $metadata,
        );
    }

    /** @api */
    public function id(): InterviewAccessEventId
    {
        return $this->id;
    }

    /** @api */
    public function interviewId(): ?InterviewId
    {
        return $this->interviewId;
    }

    /** @api */
    public function eventType(): InterviewAccessEventType
    {
        return $this->eventType;
    }

    /** @api */
    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /** @api */
    public function actorIdentifier(): ?string
    {
        return $this->actorIdentifier;
    }

    /** @api */
    public function actorRole(): ?string
    {
        return $this->actorRole;
    }

    /**
     * @api
     *
     * @return array<string, scalar|null>
     */
    public function metadata(): array
    {
        return $this->metadata;
    }
}
