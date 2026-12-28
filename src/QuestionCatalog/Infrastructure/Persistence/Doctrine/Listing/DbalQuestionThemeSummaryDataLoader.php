<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Listing;

use App\QuestionCatalog\Application\DTO\QuestionThemeSummary;
use App\QuestionCatalog\Application\Listing\QuestionThemeSummaryDataLoaderInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

final class DbalQuestionThemeSummaryDataLoader implements QuestionThemeSummaryDataLoaderInterface, ResetInterface
{
    /** @var array<string, QuestionThemeSummary> */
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

        /** @var list<array{id: string, name: string, status: string, display_order: int|string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, name, status, display_order FROM question_themes WHERE id IN (:ids)',
            ['ids' => array_values(array_unique($ids))],
            ['ids' => ArrayParameterType::STRING],
        );

        foreach ($rows as $row) {
            $this->cache[$row['id']] = new QuestionThemeSummary(
                id: $row['id'],
                name: $row['name'],
                status: $row['status'],
                displayOrder: (int) $row['display_order'],
            );
        }
    }

    public function resolve(int|string $id): QuestionThemeSummary
    {
        $key = (string) $id;
        if (!isset($this->cache[$key])) {
            throw new \OutOfBoundsException(sprintf('Question theme summary "%s" was not preloaded.', $key));
        }

        return $this->cache[$key];
    }

    public function reset(): void
    {
        $this->cache = [];
    }
}
