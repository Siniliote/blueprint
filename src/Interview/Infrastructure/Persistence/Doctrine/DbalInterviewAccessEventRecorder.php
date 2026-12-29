<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Application\Service\InterviewAccessEventRecorderInterface;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Contracts\Service\ResetInterface;

/**
 * @phpstan-import-type Params from DriverManager
 */
final class DbalInterviewAccessEventRecorder implements InterviewAccessEventRecorderInterface, ResetInterface
{
    private ?Connection $auditConnection = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly InterviewIdGenerator $idGenerator,
    ) {
    }

    public function record(
        InterviewAccessEventType $type,
        ?InterviewId $interviewId,
        \DateTimeImmutable $occurredAt,
        ?string $actorIdentifier,
        ?string $actorRole,
        array $metadata = [],
    ): void {
        $utc = new \DateTimeZone('UTC');

        $this->getAuditConnection()->insert('interview_access_events', [
            'id' => $this->idGenerator->nextAccessEventId()->toString(),
            'interview_id' => $interviewId?->toString(),
            'event_type' => $type->value,
            'occurred_at' => $occurredAt->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            'actor_identifier' => $actorIdentifier,
            'actor_role' => $actorRole,
            'metadata' => json_encode($metadata, \JSON_THROW_ON_ERROR),
        ]);
    }

    public function reset(): void
    {
        if (null !== $this->auditConnection) {
            $this->auditConnection->close();
            $this->auditConnection = null;
        }
    }

    private function getAuditConnection(): Connection
    {
        if (null === $this->auditConnection) {
            /** @var Params $params */
            $params = $this->connection->getParams();

            // Dedicated connection outside the ORM transaction so security events survive rollbacks.
            $this->auditConnection = DriverManager::getConnection($params);
        }

        return $this->auditConnection;
    }
}
