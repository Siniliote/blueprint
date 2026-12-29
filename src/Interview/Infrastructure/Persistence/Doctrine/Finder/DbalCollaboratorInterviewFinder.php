<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Finder;

use App\Interview\Application\DTO\CollaboratorInterviewQuestionView;
use App\Interview\Application\DTO\CollaboratorInterviewView;
use App\Interview\Application\DTO\UnlockedSessionMetadataView;
use App\Interview\Application\Query\CollaboratorInterviewFinderInterface;
use App\Interview\Domain\ValueObject\CollaboratorFeedbackStatus;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Interview\Domain\ValueObject\LeadFeedbackVisibility;
use Doctrine\DBAL\Connection;

final readonly class DbalCollaboratorInterviewFinder implements CollaboratorInterviewFinderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findByInterviewId(InterviewId $interviewId): ?CollaboratorInterviewView
    {
        /** @var array{id: string, collaborator_name: string, collaborator_profile: string, period: string, status: string, template_captured_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    i.id,
                    c.display_name AS collaborator_name,
                    i.collaborator_profile,
                    i.period,
                    i.status,
                    i.template_captured_at
                FROM interviews i
                INNER JOIN collaborators c ON c.id = i.collaborator_id
                WHERE i.id = :interviewId
                SQL,
            ['interviewId' => $interviewId->toString()],
        );

        if (false === $row) {
            return null;
        }

        // Security projection: never select lead_feedback_draft or private_note columns for collaborators.
        /** @var list<array{id: string, theme_name: string, theme_display_order: int|string, question_label: string, required: bool|int|string, display_order: int|string, collaborator_answer: ?string, lead_feedback_visibility: string, shared_feedback: ?string}> $entryRows */
        $entryRows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT
                    e.id,
                    e.theme_name,
                    e.theme_display_order,
                    e.question_label,
                    e.required,
                    e.display_order,
                    e.collaborator_answer,
                    e.lead_feedback_visibility,
                    CASE
                        WHEN e.lead_feedback_visibility = 'SHARED' THEN e.lead_feedback_shared
                        ELSE NULL
                    END AS shared_feedback
                FROM interview_question_entries e
                WHERE e.interview_id = :interviewId
                ORDER BY e.theme_display_order ASC, e.source_theme_id ASC, e.display_order ASC, e.source_question_id ASC
                SQL,
            ['interviewId' => $row['id']],
        );

        $utc = new \DateTimeZone('UTC');

        return new CollaboratorInterviewView(
            interviewId: $row['id'],
            collaboratorName: $row['collaborator_name'],
            collaboratorProfile: CollaboratorProfile::from($row['collaborator_profile']),
            period: $row['period'],
            status: InterviewStatus::from($row['status']),
            templateCapturedAt: (new \DateTimeImmutable($row['template_captured_at'], $utc))->setTimezone($utc),
            questions: array_map(self::hydrateQuestion(...), $entryRows),
        );
    }

    public function findEntryByIdAndInterviewId(
        InterviewQuestionEntryId $entryId,
        InterviewId $interviewId,
    ): ?CollaboratorInterviewQuestionView {
        // Security projection: never select lead_feedback_draft or private_note columns for collaborators.
        /** @var array{id: string, theme_name: string, theme_display_order: int|string, question_label: string, required: bool|int|string, display_order: int|string, collaborator_answer: ?string, lead_feedback_visibility: string, shared_feedback: ?string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    e.id,
                    e.theme_name,
                    e.theme_display_order,
                    e.question_label,
                    e.required,
                    e.display_order,
                    e.collaborator_answer,
                    e.lead_feedback_visibility,
                    CASE
                        WHEN e.lead_feedback_visibility = 'SHARED' THEN e.lead_feedback_shared
                        ELSE NULL
                    END AS shared_feedback
                FROM interview_question_entries e
                WHERE e.id = :entryId
                  AND e.interview_id = :interviewId
                SQL,
            [
                'entryId' => $entryId->toString(),
                'interviewId' => $interviewId->toString(),
            ],
        );

        if (false === $row) {
            return null;
        }

        return self::hydrateQuestion($row);
    }

    public function findSessionMetadataById(InterviewAccessSessionId $sessionId): ?UnlockedSessionMetadataView
    {
        /** @var array{expires_at: string, absolute_expires_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    expires_at,
                    absolute_expires_at
                FROM interview_access_sessions
                WHERE id = :sessionId
                SQL,
            ['sessionId' => $sessionId->toString()],
        );

        if (false === $row) {
            return null;
        }

        $utc = new \DateTimeZone('UTC');

        return new UnlockedSessionMetadataView(
            expiresAt: (new \DateTimeImmutable($row['expires_at'], $utc))->setTimezone($utc),
            absoluteExpiresAt: (new \DateTimeImmutable($row['absolute_expires_at'], $utc))->setTimezone($utc),
        );
    }

    /**
     * @param array{id: string, theme_name: string, theme_display_order: int|string, question_label: string, required: bool|int|string, display_order: int|string, collaborator_answer: ?string, lead_feedback_visibility: string, shared_feedback: ?string} $row
     */
    private static function hydrateQuestion(array $row): CollaboratorInterviewQuestionView
    {
        $visibility = LeadFeedbackVisibility::from($row['lead_feedback_visibility']);
        $feedbackStatus = match ($visibility) {
            LeadFeedbackVisibility::NONE => CollaboratorFeedbackStatus::NONE,
            LeadFeedbackVisibility::DRAFT => CollaboratorFeedbackStatus::IN_PROGRESS,
            LeadFeedbackVisibility::SHARED => CollaboratorFeedbackStatus::SHARED,
        };

        return new CollaboratorInterviewQuestionView(
            entryId: $row['id'],
            themeName: $row['theme_name'],
            themeDisplayOrder: (int) $row['theme_display_order'],
            label: $row['question_label'],
            required: filter_var($row['required'], \FILTER_VALIDATE_BOOLEAN),
            displayOrder: (int) $row['display_order'],
            answer: $row['collaborator_answer'],
            feedbackStatus: $feedbackStatus,
            sharedFeedback: LeadFeedbackVisibility::SHARED === $visibility ? $row['shared_feedback'] : null,
        );
    }
}
