<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Finder;

use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\QuestionCatalog\Application\Query\QuestionThemeFinderInterface;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use Doctrine\DBAL\Connection;

final readonly class DbalQuestionThemeFinder implements QuestionThemeFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findById(ThemeId $id): ?QuestionThemeView
    {
        /** @var array{id: string, name: string, status: string, display_order: int|string, created_at: string, updated_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT id, name, status, display_order, created_at, updated_at FROM question_themes WHERE id = :id',
            ['id' => $id->toString()],
        );

        if (false === $row) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function findAll(?ThemeStatus $status = null): array
    {
        if (null !== $status) {
            /** @var list<array{id: string, name: string, status: string, display_order: int|string, created_at: string, updated_at: string}> $rows */
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, name, status, display_order, created_at, updated_at FROM question_themes WHERE status = :status ORDER BY display_order ASC, id ASC',
                ['status' => $status->value],
            );
        } else {
            /** @var list<array{id: string, name: string, status: string, display_order: int|string, created_at: string, updated_at: string}> $rows */
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, name, status, display_order, created_at, updated_at FROM question_themes ORDER BY display_order ASC, id ASC',
            );
        }

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * @param array{id: string, name: string, status: string, display_order: int|string, created_at: string, updated_at: string} $row
     */
    private function hydrate(array $row): QuestionThemeView
    {
        $utc = new \DateTimeZone('UTC');

        return new QuestionThemeView(
            id: $row['id'],
            name: $row['name'],
            status: $row['status'],
            displayOrder: (int) $row['display_order'],
            createdAt: (new \DateTimeImmutable($row['created_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            updatedAt: (new \DateTimeImmutable($row['updated_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
