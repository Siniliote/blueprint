<?php

declare(strict_types=1);

namespace App\Interview\Domain\Entity;

use App\Interview\Domain\Event\InterviewAccessPasswordWasReset;
use App\Interview\Domain\Event\InterviewAccessWasGenerated;
use App\Interview\Domain\Event\InterviewAccessWasRegenerated;
use App\Interview\Domain\Event\InterviewAccessWasRevoked;
use App\Interview\Domain\Exception\InterviewAccessNotActiveException;
use App\Interview\Domain\Exception\InvalidAccessExpirationException;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\ValueObject\EventId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'interview_accesses')]
#[ORM\UniqueConstraint(name: 'uniq_interview_accesses_token_hash', columns: ['token_hash'])]
class InterviewAccess extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'interview_access_id')]
    private InterviewAccessId $id;

    #[ORM\OneToOne(targetEntity: Interview::class)]
    #[ORM\JoinColumn(name: 'interview_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Interview $interview;

    #[ORM\Column(name: 'token_hash', type: 'access_token_hash', length: AccessTokenHash::LENGTH)]
    private AccessTokenHash $tokenHash;

    #[ORM\Column(name: 'password_hash', type: 'string', length: 255)]
    private string $passwordHash;

    #[ORM\Column(name: 'credential_version', type: 'integer', options: ['default' => 1])]
    private int $credentialVersion;

    #[ORM\Column(type: 'string', length: 16, enumType: InterviewAccessStatus::class)]
    private InterviewAccessStatus $status;

    #[ORM\Column(name: 'expires_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'revoked_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $revokedAt;

    #[ORM\Column(name: 'last_accessed_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastAccessedAt;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        InterviewAccessId $id,
        Interview $interview,
        AccessTokenHash $tokenHash,
        string $passwordHash,
        ?\DateTimeImmutable $expiresAt,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->interview = $interview;
        $this->tokenHash = $tokenHash;
        $this->passwordHash = $passwordHash;
        $this->credentialVersion = 1;
        $this->status = InterviewAccessStatus::ACTIVE;
        $this->expiresAt = $expiresAt;
        $this->revokedAt = null;
        $this->lastAccessedAt = null;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public static function generate(
        InterviewAccessId $id,
        Interview $interview,
        AccessTokenHash $tokenHash,
        string $passwordHash,
        ?\DateTimeImmutable $expiresAt,
        \DateTimeImmutable $now,
    ): self {
        if (null !== $expiresAt && $expiresAt <= $now) {
            throw InvalidAccessExpirationException::mustBeInFuture($expiresAt, $now);
        }

        $access = new self(
            id: $id,
            interview: $interview,
            tokenHash: $tokenHash,
            passwordHash: $passwordHash,
            expiresAt: $expiresAt,
            createdAt: $now,
        );

        $access->raise(new InterviewAccessWasGenerated(
            eventId: EventId::generate(),
            aggregateId: $access->id,
            occurredOn: $now,
            interviewId: $access->interview->id()->toString(),
            expiresAt: $access->expiresAt,
        ));

        return $access;
    }

    public function effectiveStatus(\DateTimeImmutable $now): InterviewAccessStatus
    {
        if (InterviewAccessStatus::REVOKED === $this->status || null !== $this->revokedAt) {
            return InterviewAccessStatus::REVOKED;
        }

        if (null !== $this->expiresAt && $this->expiresAt <= $now) {
            return InterviewAccessStatus::EXPIRED;
        }

        return InterviewAccessStatus::ACTIVE;
    }

    public function resetPassword(string $newPasswordHash, \DateTimeImmutable $now): void
    {
        $effectiveStatus = $this->effectiveStatus($now);
        if (InterviewAccessStatus::ACTIVE !== $effectiveStatus) {
            throw InterviewAccessNotActiveException::withStatus($this->interview->id(), $effectiveStatus);
        }

        $this->passwordHash = $newPasswordHash;
        ++$this->credentialVersion;
        $this->updatedAt = $now;

        $this->raise(new InterviewAccessPasswordWasReset(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            interviewId: $this->interview->id()->toString(),
            credentialVersion: $this->credentialVersion,
        ));
    }

    public function revoke(\DateTimeImmutable $now): void
    {
        $effectiveStatus = $this->effectiveStatus($now);
        if (InterviewAccessStatus::ACTIVE !== $effectiveStatus) {
            throw InterviewAccessNotActiveException::withStatus($this->interview->id(), $effectiveStatus);
        }

        $this->status = InterviewAccessStatus::REVOKED;
        $this->revokedAt = $now;
        ++$this->credentialVersion;
        $this->updatedAt = $now;

        $this->raise(new InterviewAccessWasRevoked(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            interviewId: $this->interview->id()->toString(),
            credentialVersion: $this->credentialVersion,
        ));
    }

    public function regenerate(
        AccessTokenHash $newTokenHash,
        ?string $newPasswordHash,
        ?\DateTimeImmutable $expiresAt,
        \DateTimeImmutable $now,
    ): void {
        if (null !== $expiresAt && $expiresAt <= $now) {
            throw InvalidAccessExpirationException::mustBeInFuture($expiresAt, $now);
        }

        $this->tokenHash = $newTokenHash;
        $passwordChanged = null !== $newPasswordHash;
        if (null !== $newPasswordHash) {
            $this->passwordHash = $newPasswordHash;
        }
        ++$this->credentialVersion;
        $this->status = InterviewAccessStatus::ACTIVE;
        $this->revokedAt = null;
        $this->expiresAt = $expiresAt;
        $this->updatedAt = $now;

        $this->raise(new InterviewAccessWasRegenerated(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            interviewId: $this->interview->id()->toString(),
            passwordChanged: $passwordChanged,
            credentialVersion: $this->credentialVersion,
            expiresAt: $this->expiresAt,
        ));
    }

    /** @api */
    public function recordSuccessfulAccess(\DateTimeImmutable $now): void
    {
        $this->lastAccessedAt = $now;
        $this->updatedAt = $now;
    }

    /** @api */
    public function id(): InterviewAccessId
    {
        return $this->id;
    }

    /** @api */
    public function interview(): Interview
    {
        return $this->interview;
    }

    /** @api */
    public function interviewId(): InterviewId
    {
        return $this->interview->id();
    }

    /** @api */
    public function tokenHash(): AccessTokenHash
    {
        return $this->tokenHash;
    }

    /** @api */
    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function credentialVersion(): int
    {
        return $this->credentialVersion;
    }

    /** @api */
    public function status(): InterviewAccessStatus
    {
        return $this->status;
    }

    /** @api */
    public function expiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /** @api */
    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    /** @api */
    public function lastAccessedAt(): ?\DateTimeImmutable
    {
        return $this->lastAccessedAt;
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
