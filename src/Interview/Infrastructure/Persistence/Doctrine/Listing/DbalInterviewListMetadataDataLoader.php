<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Listing;

use App\Interview\Application\DTO\InterviewListMetadata;
use App\Interview\Application\Listing\InterviewListMetadataDataLoaderInterface;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Service\ResetInterface;

final class DbalInterviewListMetadataDataLoader implements InterviewListMetadataDataLoaderInterface, ResetInterface
{
    /** @var array<string, InterviewListMetadata> */
    private array $cache = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    public function preload(array $ids): void
    {
        $this->cache = [];

        if ([] === $ids) {
            return;
        }

        /** @var list<array{interview_id: string, collaborator_id: string, collaborator_name: string, access_status: ?string, access_expires_at: ?string, access_revoked_at: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT
                    i.id AS interview_id,
                    i.collaborator_id,
                    c.display_name AS collaborator_name,
                    a.status AS access_status,
                    a.expires_at AS access_expires_at,
                    a.revoked_at AS access_revoked_at
                FROM interviews i
                INNER JOIN collaborators c ON c.id = i.collaborator_id
                LEFT JOIN interview_accesses a ON a.interview_id = i.id
                WHERE i.id IN (:ids)
                SQL,
            ['ids' => array_values(array_unique($ids))],
            ['ids' => ArrayParameterType::STRING],
        );

        $utc = new \DateTimeZone('UTC');
        $now = $this->clock->now()->setTimezone($utc);

        foreach ($rows as $row) {
            $this->cache[$row['interview_id']] = new InterviewListMetadata(
                collaboratorId: $row['collaborator_id'],
                collaboratorName: $row['collaborator_name'],
                accessStatus: self::resolveEffectiveStatus(
                    $row['access_status'],
                    $row['access_expires_at'],
                    $row['access_revoked_at'],
                    $utc,
                    $now,
                ),
            );
        }
    }

    public function resolve(int|string $id): InterviewListMetadata
    {
        $key = (string) $id;
        if (!isset($this->cache[$key])) {
            throw new \OutOfBoundsException(sprintf('Interview list metadata "%s" was not preloaded.', $key));
        }

        return $this->cache[$key];
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    private static function resolveEffectiveStatus(
        ?string $storedStatus,
        ?string $rawExpiresAt,
        ?string $rawRevokedAt,
        \DateTimeZone $utc,
        \DateTimeImmutable $now,
    ): InterviewAccessStatus {
        if (null === $storedStatus) {
            return InterviewAccessStatus::INACTIVE;
        }

        if (InterviewAccessStatus::REVOKED->value === $storedStatus || null !== $rawRevokedAt) {
            return InterviewAccessStatus::REVOKED;
        }

        if (null !== $rawExpiresAt) {
            $expiresAt = (new \DateTimeImmutable($rawExpiresAt, $utc))->setTimezone($utc);
            if ($expiresAt <= $now) {
                return InterviewAccessStatus::EXPIRED;
            }
        }

        return InterviewAccessStatus::ACTIVE;
    }
}
