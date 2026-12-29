<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Finder;

use App\QuestionCatalog\Application\DTO\QuestionView;
use App\QuestionCatalog\Application\Query\QuestionFinderInterface;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use Doctrine\DBAL\Connection;

final readonly class DbalQuestionFinder implements QuestionFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findById(QuestionId $id): ?QuestionView
    {
        /** @var array{id: string, theme_id: string, theme_name: string, label: string, role_target: string, required: bool|int|string, display_order: int|string, status: string, created_at: string, updated_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    q.id,
                    q.theme_id,
                    t.name AS theme_name,
                    q.label,
                    q.role_target,
                    q.required,
                    q.display_order,
                    q.status,
                    q.created_at,
                    q.updated_at
                FROM questions q
                INNER JOIN question_themes t ON t.id = q.theme_id
                WHERE q.id = :id
                SQL,
            ['id' => $id->toString()],
        );

        if (false === $row) {
            return null;
        }

        $utc = new \DateTimeZone('UTC');

        return new QuestionView(
            id: $row['id'],
            themeId: $row['theme_id'],
            themeName: $row['theme_name'],
            label: $row['label'],
            roleTarget: $row['role_target'],
            required: filter_var($row['required'], \FILTER_VALIDATE_BOOLEAN),
            displayOrder: (int) $row['display_order'],
            status: $row['status'],
            createdAt: (new \DateTimeImmutable($row['created_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            updatedAt: (new \DateTimeImmutable($row['updated_at'], $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
