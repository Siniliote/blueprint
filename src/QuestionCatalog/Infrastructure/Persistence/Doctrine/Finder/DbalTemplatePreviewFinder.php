<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Finder;

use App\QuestionCatalog\Application\Query\TemplatePreviewFinderInterface;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final readonly class DbalTemplatePreviewFinder implements TemplatePreviewFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findActiveQuestionsForProfile(TemplateProfile $profile): array
    {
        $roleTargets = array_map(
            static fn (RoleTarget $roleTarget): string => $roleTarget->value,
            $profile->includedRoleTargets(),
        );

        /** @var list<array{question_id: string, theme_id: string, theme_name: string, theme_display_order: int|string, label: string, role_target: string, required: bool|int|string, display_order: int|string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT
                    q.id AS question_id,
                    q.theme_id,
                    t.name AS theme_name,
                    t.display_order AS theme_display_order,
                    q.label,
                    q.role_target,
                    q.required,
                    q.display_order
                FROM questions q
                INNER JOIN question_themes t ON t.id = q.theme_id
                WHERE q.status = :questionStatus
                  AND t.status = :themeStatus
                  AND q.role_target IN (:roleTargets)
                ORDER BY t.display_order ASC, t.id ASC, q.display_order ASC, q.id ASC
                SQL,
            [
                'questionStatus' => QuestionStatus::ACTIVE->value,
                'themeStatus' => ThemeStatus::VISIBLE->value,
                'roleTargets' => $roleTargets,
            ],
            [
                'roleTargets' => ArrayParameterType::STRING,
            ],
        );

        return array_map(
            static fn (array $row): TemplateQuestionSnapshot => new TemplateQuestionSnapshot(
                questionId: QuestionId::fromString($row['question_id']),
                themeId: ThemeId::fromString($row['theme_id']),
                themeName: $row['theme_name'],
                themeDisplayOrder: (int) $row['theme_display_order'],
                label: $row['label'],
                roleTarget: RoleTarget::from($row['role_target']),
                required: filter_var($row['required'], \FILTER_VALIDATE_BOOLEAN),
                displayOrder: (int) $row['display_order'],
            ),
            $rows,
        );
    }
}
