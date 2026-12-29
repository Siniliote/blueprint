<?php

declare(strict_types=1);

namespace App\Interview\Domain\Entity;

use App\Interview\Domain\Event\InterviewWasAccessedByCollaborator;
use App\Interview\Domain\Event\InterviewWasOpened;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\ValueObject\EventId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'interviews')]
#[ORM\UniqueConstraint(name: 'uniq_interviews_collaborator_period', columns: ['collaborator_id', 'normalized_period'])]
#[ORM\Index(name: 'idx_interviews_status_created', columns: ['status', 'created_at'])]
class Interview extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'interview_id')]
    private InterviewId $id;

    #[ORM\ManyToOne(targetEntity: Collaborator::class)]
    #[ORM\JoinColumn(name: 'collaborator_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private Collaborator $collaborator;

    #[ORM\Column(name: 'collaborator_profile', type: 'string', length: 16, enumType: CollaboratorProfile::class)]
    private CollaboratorProfile $collaboratorProfile;

    #[ORM\Column(type: 'interview_period', length: InterviewPeriod::MAX_LENGTH)]
    private InterviewPeriod $period;

    #[ORM\Column(name: 'normalized_period', type: 'string', length: InterviewPeriod::NORMALIZED_MAX_LENGTH)]
    private string $normalizedPeriod;

    #[ORM\Column(type: 'string', length: 24, enumType: InterviewStatus::class)]
    private InterviewStatus $status;

    #[ORM\Column(name: 'template_captured_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $templateCapturedAt;

    #[ORM\Column(name: 'last_collaborator_accessed_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastCollaboratorAccessedAt;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Unmapped domain collection holding frozen entries created during Interview::open()
     * so DoctrineInterviewRepository::save() persists them without coupling Domain to Doctrine Collections.
     *
     * @var list<InterviewQuestionEntry>
     */
    private array $entries = [];

    private function __construct(
        InterviewId $id,
        Collaborator $collaborator,
        InterviewPeriod $period,
        \DateTimeImmutable $templateCapturedAt,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->collaborator = $collaborator;
        $this->collaboratorProfile = $collaborator->profile();
        $this->period = $period;
        $this->normalizedPeriod = $period->normalized();
        $this->status = InterviewStatus::PREPARATION;
        $this->templateCapturedAt = $templateCapturedAt;
        $this->lastCollaboratorAccessedAt = null;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    /**
     * @param list<FrozenQuestionData> $frozenQuestions
     */
    public static function open(
        InterviewId $id,
        Collaborator $collaborator,
        InterviewPeriod $period,
        \DateTimeImmutable $templateCapturedAt,
        array $frozenQuestions,
        InterviewIdGenerator $idGenerator,
        \DateTimeImmutable $now,
    ): self {
        $interview = new self(
            id: $id,
            collaborator: $collaborator,
            period: $period,
            templateCapturedAt: $templateCapturedAt,
            createdAt: $now,
        );

        foreach ($frozenQuestions as $frozenQuestion) {
            $interview->entries[] = InterviewQuestionEntry::freeze(
                id: $idGenerator->nextQuestionEntryId(),
                interview: $interview,
                frozenQuestion: $frozenQuestion,
                now: $now,
            );
        }

        $interview->raise(new InterviewWasOpened(
            eventId: EventId::generate(),
            aggregateId: $interview->id,
            occurredOn: $now,
            collaboratorId: $interview->collaborator->id()->toString(),
            collaboratorProfile: $interview->collaboratorProfile->value,
            period: $interview->period->toString(),
            questionCount: \count($interview->entries),
            templateCapturedAt: $interview->templateCapturedAt,
        ));

        return $interview;
    }

    public function recordCollaboratorAccess(\DateTimeImmutable $now): void
    {
        $this->lastCollaboratorAccessedAt = $now;
        $this->updatedAt = $now;

        $this->raise(new InterviewWasAccessedByCollaborator(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            collaboratorId: $this->collaborator->id()->toString(),
        ));
    }

    public function isEditableForCollaboratorPreparation(): bool
    {
        return InterviewStatus::PREPARATION === $this->status;
    }

    public function id(): InterviewId
    {
        return $this->id;
    }

    /** @api */
    public function collaborator(): Collaborator
    {
        return $this->collaborator;
    }

    /** @api */
    public function collaboratorId(): CollaboratorId
    {
        return $this->collaborator->id();
    }

    public function collaboratorProfile(): CollaboratorProfile
    {
        return $this->collaboratorProfile;
    }

    public function period(): InterviewPeriod
    {
        return $this->period;
    }

    /** @api */
    public function normalizedPeriod(): string
    {
        return $this->normalizedPeriod;
    }

    public function status(): InterviewStatus
    {
        return $this->status;
    }

    /** @api */
    public function templateCapturedAt(): \DateTimeImmutable
    {
        return $this->templateCapturedAt;
    }

    public function lastCollaboratorAccessedAt(): ?\DateTimeImmutable
    {
        return $this->lastCollaboratorAccessedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @api
     *
     * @return list<InterviewQuestionEntry>
     */
    public function entries(): array
    {
        return $this->entries;
    }
}
