<?php

declare(strict_types=1);

namespace App\Interview\Domain\Entity;

use App\Interview\Domain\Event\CollaboratorWasCreated;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\ValueObject\EventId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'collaborators')]
#[ORM\UniqueConstraint(name: 'uniq_collaborators_normalized_name', columns: ['normalized_name'])]
class Collaborator extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'collaborator_id')]
    private CollaboratorId $id;

    #[ORM\Column(name: 'display_name', type: 'collaborator_name', length: CollaboratorName::MAX_LENGTH)]
    private CollaboratorName $displayName;

    #[ORM\Column(name: 'normalized_name', type: 'string', length: CollaboratorName::NORMALIZED_MAX_LENGTH)]
    private string $normalizedName;

    #[ORM\Column(type: 'string', length: 16, enumType: CollaboratorProfile::class)]
    private CollaboratorProfile $profile;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $active;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        CollaboratorId $id,
        CollaboratorName $displayName,
        CollaboratorProfile $profile,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->displayName = $displayName;
        $this->normalizedName = $displayName->normalized();
        $this->profile = $profile;
        $this->active = true;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public static function create(
        CollaboratorId $id,
        CollaboratorName $displayName,
        CollaboratorProfile $profile,
        \DateTimeImmutable $now,
    ): self {
        $collaborator = new self($id, $displayName, $profile, $now);

        $collaborator->raise(new CollaboratorWasCreated(
            eventId: EventId::generate(),
            aggregateId: $collaborator->id,
            occurredOn: $now,
            displayName: $collaborator->displayName->toString(),
            profile: $collaborator->profile->value,
        ));

        return $collaborator;
    }

    public function id(): CollaboratorId
    {
        return $this->id;
    }

    /** @api */
    public function displayName(): CollaboratorName
    {
        return $this->displayName;
    }

    /** @api */
    public function normalizedName(): string
    {
        return $this->normalizedName;
    }

    public function profile(): CollaboratorProfile
    {
        return $this->profile;
    }

    /** @api */
    public function isActive(): bool
    {
        return $this->active;
    }

    /** @api */
    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @api */
    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
