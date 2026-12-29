<?php

declare(strict_types=1);

namespace App\Interview\Domain\Entity;

use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'interview_access_sessions')]
#[ORM\Index(name: 'idx_interview_sessions_access_active', columns: ['interview_access_id', 'revoked_at'])]
#[ORM\Index(name: 'idx_interview_sessions_expires_at', columns: ['expires_at'])]
#[ORM\UniqueConstraint(name: 'uniq_interview_access_sessions_token_hash', columns: ['token_hash'])]
class InterviewAccessSession
{
    public const int SLIDING_TTL_SECONDS = 1800;
    public const int ABSOLUTE_TTL_SECONDS = 7200;

    #[ORM\Id]
    #[ORM\Column(type: 'interview_access_session_id')]
    private InterviewAccessSessionId $id;

    #[ORM\ManyToOne(targetEntity: InterviewAccess::class)]
    #[ORM\JoinColumn(name: 'interview_access_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private InterviewAccess $interviewAccess;

    #[ORM\Column(name: 'interview_id', type: 'interview_id')]
    private InterviewId $interviewId;

    #[ORM\Column(name: 'collaborator_id', type: 'collaborator_id')]
    private CollaboratorId $collaboratorId;

    #[ORM\Column(name: 'token_hash', type: 'access_token_hash', length: AccessTokenHash::LENGTH)]
    private AccessTokenHash $tokenHash;

    #[ORM\Column(name: 'credential_version', type: 'integer')]
    private int $credentialVersion;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'expires_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'absolute_expires_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $absoluteExpiresAt;

    #[ORM\Column(name: 'last_seen_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt;

    #[ORM\Column(name: 'revoked_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $revokedAt;

    #[ORM\Column(name: 'revocation_reason', type: 'string', length: 64, nullable: true)]
    private ?string $revocationReason;

    private function __construct(
        InterviewAccessSessionId $id,
        InterviewAccess $interviewAccess,
        InterviewId $interviewId,
        CollaboratorId $collaboratorId,
        AccessTokenHash $tokenHash,
        int $credentialVersion,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $expiresAt,
        \DateTimeImmutable $absoluteExpiresAt,
    ) {
        $this->id = $id;
        $this->interviewAccess = $interviewAccess;
        $this->interviewId = $interviewId;
        $this->collaboratorId = $collaboratorId;
        $this->tokenHash = $tokenHash;
        $this->credentialVersion = $credentialVersion;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt;
        $this->absoluteExpiresAt = $absoluteExpiresAt;
        $this->lastSeenAt = null;
        $this->revokedAt = null;
        $this->revocationReason = null;
    }

    public static function issue(
        InterviewAccessSessionId $id,
        InterviewAccess $access,
        InterviewId $interviewId,
        CollaboratorId $collaboratorId,
        AccessTokenHash $tokenHash,
        \DateTimeImmutable $now,
    ): self {
        $slidingExpiresAt = $now->modify(sprintf('+%d seconds', self::SLIDING_TTL_SECONDS));
        $absoluteExpiresAt = $now->modify(sprintf('+%d seconds', self::ABSOLUTE_TTL_SECONDS));
        $accessExpiresAt = $access->expiresAt();

        if (null !== $accessExpiresAt && $accessExpiresAt < $absoluteExpiresAt) {
            $absoluteExpiresAt = $accessExpiresAt;
        }

        $expiresAt = $slidingExpiresAt < $absoluteExpiresAt ? $slidingExpiresAt : $absoluteExpiresAt;

        return new self(
            id: $id,
            interviewAccess: $access,
            interviewId: $interviewId,
            collaboratorId: $collaboratorId,
            tokenHash: $tokenHash,
            credentialVersion: $access->credentialVersion(),
            createdAt: $now,
            expiresAt: $expiresAt,
            absoluteExpiresAt: $absoluteExpiresAt,
        );
    }

    /** @api */
    public function isActive(\DateTimeImmutable $now, int $currentCredentialVersion): bool
    {
        return null === $this->revokedAt
            && $this->credentialVersion === $currentCredentialVersion
            && $now < $this->expiresAt
            && $now < $this->absoluteExpiresAt;
    }

    /** @api */
    public function touch(\DateTimeImmutable $now): void
    {
        $this->lastSeenAt = $now;
        $slidingExpiry = $now->modify(sprintf('+%d seconds', self::SLIDING_TTL_SECONDS));
        $this->expiresAt = $slidingExpiry < $this->absoluteExpiresAt ? $slidingExpiry : $this->absoluteExpiresAt;
    }

    public function revoke(\DateTimeImmutable $now, string $reason): void
    {
        if (null !== $this->revokedAt) {
            return;
        }

        $this->revokedAt = $now;
        $this->revocationReason = $reason;
    }

    /** @api */
    public function id(): InterviewAccessSessionId
    {
        return $this->id;
    }

    /** @api */
    public function interviewAccess(): InterviewAccess
    {
        return $this->interviewAccess;
    }

    /** @api */
    public function interviewId(): InterviewId
    {
        return $this->interviewId;
    }

    /** @api */
    public function collaboratorId(): CollaboratorId
    {
        return $this->collaboratorId;
    }

    /** @api */
    public function tokenHash(): AccessTokenHash
    {
        return $this->tokenHash;
    }

    /** @api */
    public function credentialVersion(): int
    {
        return $this->credentialVersion;
    }

    /** @api */
    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @api */
    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /** @api */
    public function absoluteExpiresAt(): \DateTimeImmutable
    {
        return $this->absoluteExpiresAt;
    }

    /** @api */
    public function lastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    /** @api */
    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    /** @api */
    public function revocationReason(): ?string
    {
        return $this->revocationReason;
    }
}
