<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Finder;

use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Interview\Application\DTO\InterviewLeadView;
use App\Interview\Application\DTO\InterviewQuestionLeadView;
use App\Interview\Application\Query\InterviewLeadFinderInterface;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use Doctrine\DBAL\Connection;

final readonly class DbalInterviewLeadFinder implements InterviewLeadFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findById(InterviewId $id): ?InterviewLeadView
    {
        /** @var array{id: string, collaborator_id: string, collaborator_name: string, collaborator_profile: string, period: string, status: string, template_captured_at: string, last_collaborator_accessed_at: ?string, created_at: string, updated_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    i.id,
                    i.collaborator_id,
                    c.display_name AS collaborator_name,
                    i.collaborator_profile,
                    i.period,
                    i.status,
                    i.template_captured_at,
                    i.last_collaborator_accessed_at,
                    i.created_at,
                    i.updated_at
                FROM interviews i
                INNER JOIN collaborators c ON c.id = i.collaborator_id
                WHERE i.id = :id
                SQL,
            ['id' => $id->toString()],
        );

        if (false === $row) {
            return null;
        }

        /** @var list<array{id: string, source_question_id: string, source_theme_id: string, theme_name: string, theme_display_order: int|string, question_label: string, role_target: string, required: bool|int|string, display_order: int|string, collaborator_answer: ?string, lead_feedback_draft: ?string, lead_feedback_shared: ?string, lead_feedback_visibility: string, private_note: ?string}> $entryRows */
        $entryRows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT
                    e.id,
                    e.source_question_id,
                    e.source_theme_id,
                    e.theme_name,
                    e.theme_display_order,
                    e.question_label,
                    e.role_target,
                    e.required,
                    e.display_order,
                    e.collaborator_answer,
                    e.lead_feedback_draft,
                    e.lead_feedback_shared,
                    e.lead_feedback_visibility,
                    e.private_note
                FROM interview_question_entries e
                WHERE e.interview_id = :interviewId
                ORDER BY e.theme_display_order ASC, e.source_theme_id ASC, e.display_order ASC, e.source_question_id ASC
                SQL,
            ['interviewId' => $row['id']],
        );

        $questions = array_map(
            static fn (array $entryRow): InterviewQuestionLeadView => new InterviewQuestionLeadView(
                id: $entryRow['id'],
                sourceQuestionId: $entryRow['source_question_id'],
                sourceThemeId: $entryRow['source_theme_id'],
                themeName: $entryRow['theme_name'],
                themeDisplayOrder: (int) $entryRow['theme_display_order'],
                label: $entryRow['question_label'],
                roleTarget: $entryRow['role_target'],
                required: filter_var($entryRow['required'], \FILTER_VALIDATE_BOOLEAN),
                displayOrder: (int) $entryRow['display_order'],
                collaboratorAnswer: $entryRow['collaborator_answer'],
                leadFeedbackDraft: $entryRow['lead_feedback_draft'],
                leadFeedbackShared: $entryRow['lead_feedback_shared'],
                leadFeedbackVisibility: $entryRow['lead_feedback_visibility'],
                privateNote: $entryRow['private_note'],
            ),
            $entryRows,
        );

        $utc = new \DateTimeZone('UTC');

        return new InterviewLeadView(
            id: $row['id'],
            collaboratorId: $row['collaborator_id'],
            collaboratorName: $row['collaborator_name'],
            collaboratorProfile: $row['collaborator_profile'],
            period: $row['period'],
            status: $row['status'],
            templateCapturedAt: self::formatUtc($row['template_captured_at'], $utc),
            lastCollaboratorAccessedAt: null !== $row['last_collaborator_accessed_at']
                ? self::formatUtc($row['last_collaborator_accessed_at'], $utc)
                : null,
            access: new InterviewAccessSummaryView(
                status: InterviewAccessStatus::INACTIVE->value,
                expiresAt: null,
                revokedAt: null,
                lastAccessedAt: null,
            ),
            questions: $questions,
            createdAt: self::formatUtc($row['created_at'], $utc),
            updatedAt: self::formatUtc($row['updated_at'], $utc),
        );
    }

    private static function formatUtc(string $value, \DateTimeZone $utc): string
    {
        return (new \DateTimeImmutable($value, $utc))->setTimezone($utc)->format(\DateTimeInterface::ATOM);
    }
}
