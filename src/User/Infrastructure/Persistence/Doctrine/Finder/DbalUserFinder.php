<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Persistence\Doctrine\Finder;

use App\User\Application\DTO\UserView;
use App\User\Application\Query\UserFinderInterface;
use App\User\Domain\ValueObject\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalUserFinder implements UserFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findById(UserId $id): ?UserView
    {
        /** @var array{id: string, email: string, first_name: string, last_name: string, created_at: string, updated_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT id, email, first_name, last_name, created_at, updated_at FROM users WHERE id = :id',
            ['id' => $id->toString()],
        );

        if (false === $row) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function findAll(): array
    {
        /** @var list<array{id: string, email: string, first_name: string, last_name: string, created_at: string, updated_at: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, email, first_name, last_name, created_at, updated_at FROM users ORDER BY created_at DESC',
        );

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * @param array{id: string, email: string, first_name: string, last_name: string, created_at: string, updated_at: string} $row
     */
    private function hydrate(array $row): UserView
    {
        $utc = new \DateTimeZone('UTC');

        return new UserView(
            id: $row['id'],
            email: $row['email'],
            firstName: $row['first_name'],
            lastName: $row['last_name'],
            createdAt: (new \DateTimeImmutable($row['created_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            updatedAt: (new \DateTimeImmutable($row['updated_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
