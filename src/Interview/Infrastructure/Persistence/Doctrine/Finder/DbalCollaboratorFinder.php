<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Finder;

use App\Interview\Application\DTO\CollaboratorView;
use App\Interview\Application\Query\CollaboratorFinderInterface;
use App\Interview\Domain\ValueObject\CollaboratorId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class DbalCollaboratorFinder implements CollaboratorFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findById(CollaboratorId $id): ?CollaboratorView
    {
        /** @var array{id: string, display_name: string, profile: string, active: bool|int|string, created_at: string, updated_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT id, display_name, profile, active, created_at, updated_at FROM collaborators WHERE id = :id',
            ['id' => $id->toString()],
        );

        if (false === $row) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function findAll(?bool $active = null): array
    {
        if (null !== $active) {
            /** @var list<array{id: string, display_name: string, profile: string, active: bool|int|string, created_at: string, updated_at: string}> $rows */
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, display_name, profile, active, created_at, updated_at FROM collaborators WHERE active = :active ORDER BY display_name ASC, id ASC',
                ['active' => $active],
                ['active' => ParameterType::BOOLEAN],
            );
        } else {
            /** @var list<array{id: string, display_name: string, profile: string, active: bool|int|string, created_at: string, updated_at: string}> $rows */
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, display_name, profile, active, created_at, updated_at FROM collaborators ORDER BY display_name ASC, id ASC',
            );
        }

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * @param array{id: string, display_name: string, profile: string, active: bool|int|string, created_at: string, updated_at: string} $row
     */
    private function hydrate(array $row): CollaboratorView
    {
        $utc = new \DateTimeZone('UTC');

        return new CollaboratorView(
            id: $row['id'],
            displayName: $row['display_name'],
            profile: $row['profile'],
            active: filter_var($row['active'], \FILTER_VALIDATE_BOOLEAN),
            createdAt: (new \DateTimeImmutable($row['created_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            updatedAt: (new \DateTimeImmutable($row['updated_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
