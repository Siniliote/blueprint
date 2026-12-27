<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Persistence\Doctrine\Listing;

use App\User\Application\DTO\UserMetadata;
use App\User\Application\Listing\UserMetadataDataLoaderInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final class DbalUserMetadataDataLoader implements UserMetadataDataLoaderInterface
{
    /** @var array<string, UserMetadata> */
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

        /** @var list<array{id: string, email_domain: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, split_part(email, '@', 2) AS email_domain FROM users WHERE id IN (:ids)",
            ['ids' => array_values(array_unique($ids))],
            ['ids' => ArrayParameterType::STRING],
        );

        foreach ($rows as $row) {
            $this->cache[$row['id']] = new UserMetadata(
                emailDomain: $row['email_domain'],
            );
        }
    }

    public function resolve(int|string $id): UserMetadata
    {
        $key = (string) $id;

        return $this->cache[$key] ?? new UserMetadata(emailDomain: '');
    }
}
