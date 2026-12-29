<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Listing;

use App\Interview\Application\DTO\InterviewListMetadata;
use App\Interview\Application\Listing\InterviewListMetadataDataLoaderInterface;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

final class DbalInterviewListMetadataDataLoader implements InterviewListMetadataDataLoaderInterface, ResetInterface
{
    /** @var array<string, InterviewListMetadata> */
    private array $cache = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function preload(array $ids): void
    {
        $this->cache = [];

        if ([] === $ids) {
            return;
        }

        /** @var list<array{interview_id: string, collaborator_id: string, collaborator_name: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT
                    i.id AS interview_id,
                    i.collaborator_id,
                    c.display_name AS collaborator_name
                FROM interviews i
                INNER JOIN collaborators c ON c.id = i.collaborator_id
                WHERE i.id IN (:ids)
                SQL,
            ['ids' => array_values(array_unique($ids))],
            ['ids' => ArrayParameterType::STRING],
        );

        foreach ($rows as $row) {
            $this->cache[$row['interview_id']] = new InterviewListMetadata(
                collaboratorId: $row['collaborator_id'],
                collaboratorName: $row['collaborator_name'],
                accessStatus: InterviewAccessStatus::INACTIVE,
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
}
