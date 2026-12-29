<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Finder;

use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Interview\Application\Query\InterviewAccessSummaryFinderInterface;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

final readonly class DbalInterviewAccessSummaryFinder implements InterviewAccessSummaryFinderInterface
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    public function findByInterviewId(InterviewId $interviewId): ?InterviewAccessSummaryView
    {
        /** @var array{status: ?string, expires_at: ?string, revoked_at: ?string, last_accessed_at: ?string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    a.status,
                    a.expires_at,
                    a.revoked_at,
                    a.last_accessed_at
                FROM interviews i
                LEFT JOIN interview_accesses a ON a.interview_id = i.id
                WHERE i.id = :interviewId
                SQL,
            ['interviewId' => $interviewId->toString()],
        );

        if (false === $row) {
            return null;
        }

        $utc = new \DateTimeZone('UTC');
        $now = $this->clock->now()->setTimezone($utc);

        if (null === $row['status']) {
            return new InterviewAccessSummaryView(
                status: InterviewAccessStatus::INACTIVE->value,
                expiresAt: null,
                revokedAt: null,
                lastAccessedAt: null,
            );
        }

        $expiresAt = null !== $row['expires_at']
            ? (new \DateTimeImmutable($row['expires_at'], $utc))->setTimezone($utc)
            : null;
        $revokedAt = null !== $row['revoked_at']
            ? (new \DateTimeImmutable($row['revoked_at'], $utc))->setTimezone($utc)
            : null;
        $lastAccessedAt = null !== $row['last_accessed_at']
            ? (new \DateTimeImmutable($row['last_accessed_at'], $utc))->setTimezone($utc)
            : null;

        return new InterviewAccessSummaryView(
            status: self::resolveEffectiveStatus($row['status'], $expiresAt, $revokedAt, $now)->value,
            expiresAt: $expiresAt?->format(\DateTimeInterface::ATOM),
            revokedAt: $revokedAt?->format(\DateTimeInterface::ATOM),
            lastAccessedAt: $lastAccessedAt?->format(\DateTimeInterface::ATOM),
        );
    }

    private static function resolveEffectiveStatus(
        string $storedStatus,
        ?\DateTimeImmutable $expiresAt,
        ?\DateTimeImmutable $revokedAt,
        \DateTimeImmutable $now,
    ): InterviewAccessStatus {
        if (InterviewAccessStatus::REVOKED->value === $storedStatus || null !== $revokedAt) {
            return InterviewAccessStatus::REVOKED;
        }

        if (null !== $expiresAt && $expiresAt <= $now) {
            return InterviewAccessStatus::EXPIRED;
        }

        return InterviewAccessStatus::ACTIVE;
    }
}
