<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Finder;

use App\Interview\Application\DTO\InterviewAccessEventView;
use App\Interview\Application\Query\InterviewAccessEventFinderInterface;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewId;
use Doctrine\DBAL\Connection;

final readonly class DbalInterviewAccessEventFinder implements InterviewAccessEventFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findByInterviewId(InterviewId $interviewId): array
    {
        /** @var list<array{id: string, interview_id: ?string, event_type: string, occurred_at: string, actor_identifier: ?string, actor_role: ?string, metadata: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT
                    id,
                    interview_id,
                    event_type,
                    occurred_at,
                    actor_identifier,
                    actor_role,
                    metadata
                FROM interview_access_events
                WHERE interview_id = :interviewId
                ORDER BY occurred_at DESC, id DESC
                SQL,
            ['interviewId' => $interviewId->toString()],
        );

        $utc = new \DateTimeZone('UTC');

        return array_map(
            static fn (array $row): InterviewAccessEventView => new InterviewAccessEventView(
                id: $row['id'],
                interviewId: $row['interview_id'],
                eventType: InterviewAccessEventType::from($row['event_type']),
                occurredAt: (new \DateTimeImmutable($row['occurred_at'], $utc))->setTimezone($utc),
                actorIdentifier: $row['actor_identifier'],
                actorRole: $row['actor_role'],
                metadata: self::decodeMetadata($row['metadata']),
            ),
            $rows,
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    private static function decodeMetadata(string $raw): array
    {
        $decoded = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($decoded)) {
            return [];
        }

        $metadata = [];
        foreach ($decoded as $key => $value) {
            if (!\is_string($key)) {
                continue;
            }

            if (null === $value || \is_scalar($value)) {
                $metadata[$key] = $value;
            }
        }

        return $metadata;
    }
}
