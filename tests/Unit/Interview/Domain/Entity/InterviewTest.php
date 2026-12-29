<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\Entity;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Event\InterviewWasAccessedByCollaborator;
use App\Interview\Domain\Event\InterviewWasOpened;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Interview\Domain\ValueObject\LeadFeedbackVisibility;
use PHPUnit\Framework\TestCase;

final class InterviewTest extends TestCase
{
    public function testOpenFreezesQuestionsWithDefaultF3FieldsAndRaisesEvent(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $capturedAt = new \DateTimeImmutable('2026-03-01T09:59:55+00:00');

        $collaborator = Collaborator::create(
            id: CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            displayName: CollaboratorName::fromString('Alice Martin'),
            profile: CollaboratorProfile::BACK,
            now: $now,
        );
        $collaborator->pullDomainEvents();

        $interviewId = InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b10');
        $entryId1 = InterviewQuestionEntryId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b21');
        $entryId2 = InterviewQuestionEntryId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b22');

        $idGenerator = new class([$entryId1, $entryId2]) implements InterviewIdGenerator {
            private int $index = 0;

            /** @param list<InterviewQuestionEntryId> $entryIds */
            public function __construct(private readonly array $entryIds)
            {
            }

            public function nextCollaboratorId(): CollaboratorId
            {
                return CollaboratorId::generate();
            }

            public function nextInterviewId(): InterviewId
            {
                return InterviewId::generate();
            }

            public function nextQuestionEntryId(): InterviewQuestionEntryId
            {
                return $this->entryIds[$this->index++];
            }

            public function nextAccessId(): InterviewAccessId
            {
                return InterviewAccessId::generate();
            }

            public function nextAccessEventId(): InterviewAccessEventId
            {
                return InterviewAccessEventId::generate();
            }

            public function nextAccessSessionId(): InterviewAccessSessionId
            {
                return InterviewAccessSessionId::generate();
            }
        };

        $q1 = new FrozenQuestionData(
            sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c11',
            sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c01',
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            questionLabel: 'Explain CQRS',
            roleTarget: 'BACK',
            required: true,
            displayOrder: 10,
        );
        $q2 = new FrozenQuestionData(
            sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c12',
            sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c02',
            themeName: 'Collaboration',
            themeDisplayOrder: 2,
            questionLabel: 'How do you review pull requests?',
            roleTarget: 'ALL',
            required: false,
            displayOrder: 5,
        );

        $interview = Interview::open(
            id: $interviewId,
            collaborator: $collaborator,
            period: InterviewPeriod::fromString('  S1   2026  '),
            templateCapturedAt: $capturedAt,
            frozenQuestions: [$q1, $q2],
            idGenerator: $idGenerator,
            now: $now,
        );

        self::assertTrue($interviewId->equals($interview->id()));
        self::assertSame($collaborator, $interview->collaborator());
        self::assertTrue($collaborator->id()->equals($interview->collaboratorId()));
        self::assertSame(CollaboratorProfile::BACK, $interview->collaboratorProfile());
        self::assertSame('S1   2026', $interview->period()->toString());
        self::assertSame('s1 2026', $interview->normalizedPeriod());
        self::assertSame(InterviewStatus::PREPARATION, $interview->status());
        self::assertSame($capturedAt, $interview->templateCapturedAt());
        self::assertNull($interview->lastCollaboratorAccessedAt());
        self::assertSame($now, $interview->createdAt());
        self::assertSame($now, $interview->updatedAt());

        $entries = $interview->entries();
        self::assertCount(2, $entries);

        self::assertTrue($entryId1->equals($entries[0]->id()));
        self::assertSame($interview, $entries[0]->interview());
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c11', $entries[0]->sourceQuestionId());
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c01', $entries[0]->sourceThemeId());
        self::assertSame('Architecture', $entries[0]->themeName());
        self::assertSame(1, $entries[0]->themeDisplayOrder());
        self::assertSame('Explain CQRS', $entries[0]->questionLabel());
        self::assertSame('BACK', $entries[0]->roleTarget());
        self::assertTrue($entries[0]->isRequired());
        self::assertSame(10, $entries[0]->displayOrder());
        self::assertNull($entries[0]->collaboratorAnswer());
        self::assertNull($entries[0]->leadFeedbackDraft());
        self::assertNull($entries[0]->leadFeedbackShared());
        self::assertSame(LeadFeedbackVisibility::NONE, $entries[0]->leadFeedbackVisibility());
        self::assertNull($entries[0]->privateNote());
        self::assertSame($now, $entries[0]->createdAt());
        self::assertSame($now, $entries[0]->updatedAt());

        self::assertTrue($entryId2->equals($entries[1]->id()));
        self::assertSame($interview, $entries[1]->interview());
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c12', $entries[1]->sourceQuestionId());
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c02', $entries[1]->sourceThemeId());
        self::assertSame('Collaboration', $entries[1]->themeName());
        self::assertSame(2, $entries[1]->themeDisplayOrder());
        self::assertSame('How do you review pull requests?', $entries[1]->questionLabel());
        self::assertSame('ALL', $entries[1]->roleTarget());
        self::assertFalse($entries[1]->isRequired());
        self::assertSame(5, $entries[1]->displayOrder());
        self::assertSame(LeadFeedbackVisibility::NONE, $entries[1]->leadFeedbackVisibility());

        $events = $interview->pullDomainEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(InterviewWasOpened::class, $events[0]);
        self::assertSame('interview.interview_opened', InterviewWasOpened::eventName());
        self::assertTrue($interviewId->equals($events[0]->aggregateId()));
        self::assertSame($now, $events[0]->occurredOn());
        self::assertSame($collaborator->id()->toString(), $events[0]->collaboratorId);
        self::assertSame('BACK', $events[0]->collaboratorProfile);
        self::assertSame('S1   2026', $events[0]->period);
        self::assertSame(2, $events[0]->questionCount);
        self::assertSame($capturedAt, $events[0]->templateCapturedAt);
        self::assertSame([], $interview->pullDomainEvents());
    }

    public function testOpenSupportsEmptyFrozenQuestionTemplate(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $collaborator = Collaborator::create(
            id: CollaboratorId::generate(),
            displayName: CollaboratorName::fromString('Bob Front'),
            profile: CollaboratorProfile::FRONT,
            now: $now,
        );
        $idGenerator = new class implements InterviewIdGenerator {
            public function nextCollaboratorId(): CollaboratorId
            {
                return CollaboratorId::generate();
            }

            public function nextInterviewId(): InterviewId
            {
                return InterviewId::generate();
            }

            public function nextQuestionEntryId(): InterviewQuestionEntryId
            {
                throw new \LogicException('Must not be called when no questions are frozen.');
            }

            public function nextAccessId(): InterviewAccessId
            {
                return InterviewAccessId::generate();
            }

            public function nextAccessEventId(): InterviewAccessEventId
            {
                return InterviewAccessEventId::generate();
            }

            public function nextAccessSessionId(): InterviewAccessSessionId
            {
                return InterviewAccessSessionId::generate();
            }
        };

        $interview = Interview::open(
            id: InterviewId::generate(),
            collaborator: $collaborator,
            period: InterviewPeriod::fromString('S2 2026'),
            templateCapturedAt: $now,
            frozenQuestions: [],
            idGenerator: $idGenerator,
            now: $now,
        );

        self::assertSame([], $interview->entries());
        self::assertSame(CollaboratorProfile::FRONT, $interview->collaboratorProfile());

        $events = $interview->pullDomainEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(InterviewWasOpened::class, $events[0]);
        self::assertSame(0, $events[0]->questionCount);
    }

    public function testRecordCollaboratorAccessPreparationEditabilityAndEntryAnswerUpdate(): void
    {
        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $t1 = new \DateTimeImmutable('2026-03-01T10:15:00+00:00');
        $t2 = new \DateTimeImmutable('2026-03-01T10:30:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Back'),
            CollaboratorProfile::BACK,
            $t0,
        );
        $idGenerator = new class implements InterviewIdGenerator {
            public function nextCollaboratorId(): CollaboratorId
            {
                return CollaboratorId::generate();
            }

            public function nextInterviewId(): InterviewId
            {
                return InterviewId::generate();
            }

            public function nextQuestionEntryId(): InterviewQuestionEntryId
            {
                return InterviewQuestionEntryId::generate();
            }

            public function nextAccessId(): InterviewAccessId
            {
                return InterviewAccessId::generate();
            }

            public function nextAccessEventId(): InterviewAccessEventId
            {
                return InterviewAccessEventId::generate();
            }

            public function nextAccessSessionId(): InterviewAccessSessionId
            {
                return InterviewAccessSessionId::generate();
            }
        };

        $interview = Interview::open(
            id: InterviewId::generate(),
            collaborator: $collaborator,
            period: InterviewPeriod::fromString('S1 2026'),
            templateCapturedAt: $t0,
            frozenQuestions: [
                new FrozenQuestionData(
                    sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c11',
                    sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c01',
                    themeName: 'Architecture',
                    themeDisplayOrder: 1,
                    questionLabel: 'Explain CQRS',
                    roleTarget: 'BACK',
                    required: true,
                    displayOrder: 1,
                ),
            ],
            idGenerator: $idGenerator,
            now: $t0,
        );
        $interview->pullDomainEvents();

        self::assertTrue($interview->isEditableForCollaboratorPreparation());

        $interview->recordCollaboratorAccess($t1);
        self::assertSame($t1, $interview->lastCollaboratorAccessedAt());
        self::assertSame($t1, $interview->updatedAt());

        $events = $interview->pullDomainEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(InterviewWasAccessedByCollaborator::class, $events[0]);
        self::assertSame('interview.accessed_by_collaborator', InterviewWasAccessedByCollaborator::eventName());
        self::assertTrue($interview->id()->equals($events[0]->aggregateId()));
        self::assertSame($collaborator->id()->toString(), $events[0]->collaboratorId);
        self::assertSame($t1, $events[0]->occurredOn());

        $entry = $interview->entries()[0];
        $entry->updateCollaboratorAnswer('My preparation notes', $t2);
        self::assertSame('My preparation notes', $entry->collaboratorAnswer());
        self::assertSame($t2, $entry->updatedAt());

        $entry->updateCollaboratorAnswer(null, $t2);
        self::assertNull($entry->collaboratorAnswer());

        // Non-PREPARATION status is not editable for collaborator preparation
        (new \ReflectionClass(Interview::class))
            ->getProperty('status')
            ->setValue($interview, InterviewStatus::IN_PROGRESS);
        self::assertFalse($interview->isEditableForCollaboratorPreparation());
    }
}
