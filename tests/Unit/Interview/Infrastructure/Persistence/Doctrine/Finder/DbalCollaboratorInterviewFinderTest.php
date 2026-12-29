<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\Persistence\Doctrine\Finder;

use App\Interview\Domain\ValueObject\CollaboratorFeedbackStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Infrastructure\Persistence\Doctrine\Finder\DbalCollaboratorInterviewFinder;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class DbalCollaboratorInterviewFinderTest extends TestCase
{
    public function testPhpDoubleBarrierDropsSharedFeedbackUnlessVisibilityIsShared(): void
    {
        $interviewId = InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c6a01');
        $entryNoneId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c6a11';
        $entryDraftId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c6a12';
        $entrySharedId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c6a13';

        $connection = self::createStub(Connection::class);
        $connection->method('fetchAssociative')
            ->willReturnOnConsecutiveCalls(
                [
                    'id' => $interviewId->toString(),
                    'collaborator_name' => 'Alice Barrier',
                    'collaborator_profile' => 'BACK',
                    'period' => 'S1 2026',
                    'status' => 'PREPARATION',
                    'template_captured_at' => '2026-03-01 10:00:00+00',
                ],
                // Single-entry fetch for DRAFT where SQL hypothetically leaked a non-null shared_feedback
                [
                    'id' => $entryDraftId,
                    'theme_name' => 'Architecture',
                    'theme_display_order' => 1,
                    'question_label' => 'Draft question',
                    'required' => true,
                    'display_order' => 2,
                    'collaborator_answer' => null,
                    'lead_feedback_visibility' => 'DRAFT',
                    'shared_feedback' => 'MUST_BE_DROPPED_BY_PHP_BARRIER',
                ],
            );

        // Simulate raw SQL rows carrying non-null shared_feedback even on NONE and DRAFT
        $connection->method('fetchAllAssociative')
            ->willReturn([
                [
                    'id' => $entryNoneId,
                    'theme_name' => 'Architecture',
                    'theme_display_order' => 1,
                    'question_label' => 'None question',
                    'required' => true,
                    'display_order' => 1,
                    'collaborator_answer' => null,
                    'lead_feedback_visibility' => 'NONE',
                    'shared_feedback' => 'LEAKED_ON_NONE',
                ],
                [
                    'id' => $entryDraftId,
                    'theme_name' => 'Architecture',
                    'theme_display_order' => 1,
                    'question_label' => 'Draft question',
                    'required' => true,
                    'display_order' => 2,
                    'collaborator_answer' => null,
                    'lead_feedback_visibility' => 'DRAFT',
                    'shared_feedback' => 'LEAKED_ON_DRAFT',
                ],
                [
                    'id' => $entrySharedId,
                    'theme_name' => 'Architecture',
                    'theme_display_order' => 1,
                    'question_label' => 'Shared question',
                    'required' => false,
                    'display_order' => 3,
                    'collaborator_answer' => 'My answer',
                    'lead_feedback_visibility' => 'SHARED',
                    'shared_feedback' => 'Allowed shared feedback',
                ],
            ]);

        $finder = new DbalCollaboratorInterviewFinder($connection);
        $view = $finder->findByInterviewId($interviewId);

        self::assertNotNull($view);
        self::assertCount(3, $view->questions);

        self::assertSame(CollaboratorFeedbackStatus::NONE, $view->questions[0]->feedbackStatus);
        self::assertNull($view->questions[0]->sharedFeedback);

        self::assertSame(CollaboratorFeedbackStatus::IN_PROGRESS, $view->questions[1]->feedbackStatus);
        self::assertNull($view->questions[1]->sharedFeedback);

        self::assertSame(CollaboratorFeedbackStatus::SHARED, $view->questions[2]->feedbackStatus);
        self::assertSame('Allowed shared feedback', $view->questions[2]->sharedFeedback);

        // Single-entry lookup also enforces PHP double barrier
        $single = $finder->findEntryByIdAndInterviewId(
            InterviewQuestionEntryId::fromString($entryDraftId),
            $interviewId,
        );
        self::assertNotNull($single);
        self::assertSame(CollaboratorFeedbackStatus::IN_PROGRESS, $single->feedbackStatus);
        self::assertNull($single->sharedFeedback);
    }
}
