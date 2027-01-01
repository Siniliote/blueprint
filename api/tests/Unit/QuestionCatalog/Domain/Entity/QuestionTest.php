<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Domain\Entity;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Event\QuestionStatusWasChanged;
use App\QuestionCatalog\Domain\Event\QuestionWasCreated;
use App\QuestionCatalog\Domain\Event\QuestionWasUpdated;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use PHPUnit\Framework\TestCase;

final class QuestionTest extends TestCase
{
    public function testCreateUpdateDeactivateAndActivateRaiseDomainEvents(): void
    {
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $updatedAt = new \DateTimeImmutable('2026-01-02T10:00:00+00:00');
        $deactivatedAt = new \DateTimeImmutable('2026-01-03T10:00:00+00:00');
        $activatedAt = new \DateTimeImmutable('2026-01-04T10:00:00+00:00');

        $themeA = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            ThemeName::fromString('Backend'),
            DisplayOrder::fromInt(1),
            $createdAt,
        );
        $themeB = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02'),
            ThemeName::fromString('Frontend'),
            DisplayOrder::fromInt(2),
            $createdAt,
        );

        $questionId = QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b10');
        $question = Question::create(
            id: $questionId,
            theme: $themeA,
            label: QuestionLabel::fromString('  Explain ACID properties  '),
            roleTarget: RoleTarget::BACK,
            required: true,
            displayOrder: DisplayOrder::fromInt(3),
            now: $createdAt,
        );

        self::assertTrue($questionId->equals($question->id()));
        self::assertSame($themeA, $question->theme());
        self::assertTrue($themeA->id()->equals($question->themeId()));
        self::assertSame('Explain ACID properties', $question->label()->toString());
        self::assertSame(RoleTarget::BACK, $question->roleTarget());
        self::assertTrue($question->isRequired());
        self::assertSame(3, $question->displayOrder()->toInt());
        self::assertSame(QuestionStatus::ACTIVE, $question->status());
        self::assertSame($createdAt, $question->createdAt());
        self::assertSame($createdAt, $question->updatedAt());

        $createdEvents = $question->pullDomainEvents();
        self::assertCount(1, $createdEvents);
        self::assertInstanceOf(QuestionWasCreated::class, $createdEvents[0]);
        self::assertSame('question_catalog.question_created', QuestionWasCreated::eventName());
        self::assertTrue($questionId->equals($createdEvents[0]->aggregateId));
        self::assertSame($themeA->id()->toString(), $createdEvents[0]->themeId);
        self::assertSame('Explain ACID properties', $createdEvents[0]->label);
        self::assertSame('BACK', $createdEvents[0]->roleTarget);
        self::assertTrue($createdEvents[0]->required);
        self::assertSame(3, $createdEvents[0]->displayOrder);

        // Update all fields
        $question->update(
            theme: $themeB,
            label: QuestionLabel::fromString('Explain React reconciliation'),
            roleTarget: RoleTarget::FRONT,
            required: false,
            displayOrder: DisplayOrder::fromInt(7),
            now: $updatedAt,
        );

        self::assertSame($themeB, $question->theme());
        self::assertTrue($themeB->id()->equals($question->themeId()));
        self::assertSame('Explain React reconciliation', $question->label()->toString());
        self::assertSame(RoleTarget::FRONT, $question->roleTarget());
        self::assertFalse($question->isRequired());
        self::assertSame(7, $question->displayOrder()->toInt());
        self::assertSame($createdAt, $question->createdAt());
        self::assertSame($updatedAt, $question->updatedAt());

        $updatedEvents = $question->pullDomainEvents();
        self::assertCount(1, $updatedEvents);
        self::assertInstanceOf(QuestionWasUpdated::class, $updatedEvents[0]);
        self::assertSame('question_catalog.question_updated', QuestionWasUpdated::eventName());
        self::assertSame($themeB->id()->toString(), $updatedEvents[0]->themeId);
        self::assertSame('Explain React reconciliation', $updatedEvents[0]->label);
        self::assertSame('FRONT', $updatedEvents[0]->roleTarget);
        self::assertFalse($updatedEvents[0]->required);
        self::assertSame(7, $updatedEvents[0]->displayOrder);

        // Deactivate
        $question->deactivate($deactivatedAt);
        self::assertSame(QuestionStatus::INACTIVE, $question->status());
        self::assertSame($deactivatedAt, $question->updatedAt());

        $deactivatedEvents = $question->pullDomainEvents();
        self::assertCount(1, $deactivatedEvents);
        self::assertInstanceOf(QuestionStatusWasChanged::class, $deactivatedEvents[0]);
        self::assertSame('question_catalog.question_status_changed', QuestionStatusWasChanged::eventName());
        self::assertSame('ACTIVE', $deactivatedEvents[0]->previousStatus);
        self::assertSame('INACTIVE', $deactivatedEvents[0]->newStatus);
        self::assertSame($deactivatedAt, $deactivatedEvents[0]->occurredOn);

        // Activate
        $question->activate($activatedAt);
        self::assertSame(QuestionStatus::ACTIVE, $question->status());
        self::assertSame($activatedAt, $question->updatedAt());

        $activatedEvents = $question->pullDomainEvents();
        self::assertCount(1, $activatedEvents);
        self::assertInstanceOf(QuestionStatusWasChanged::class, $activatedEvents[0]);
        self::assertSame('INACTIVE', $activatedEvents[0]->previousStatus);
        self::assertSame('ACTIVE', $activatedEvents[0]->newStatus);
        self::assertSame($activatedAt, $activatedEvents[0]->occurredOn);
    }

    public function testUpdateRaisesEventWhenAnySinglePropertyChanges(): void
    {
        $t0 = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $themeA = QuestionTheme::create(ThemeId::generate(), ThemeName::fromString('Theme A'), DisplayOrder::fromInt(0), $t0);
        $themeB = QuestionTheme::create(ThemeId::generate(), ThemeName::fromString('Theme B'), DisplayOrder::fromInt(1), $t0);

        $question = Question::create(
            id: QuestionId::generate(),
            theme: $themeA,
            label: QuestionLabel::fromString('Initial label'),
            roleTarget: RoleTarget::ALL,
            required: false,
            displayOrder: DisplayOrder::fromInt(1),
            now: $t0,
        );
        $question->pullDomainEvents();

        // 1. Only theme changes
        $t1 = new \DateTimeImmutable('2026-01-02T10:00:00+00:00');
        $question->update($themeB, QuestionLabel::fromString('Initial label'), RoleTarget::ALL, false, DisplayOrder::fromInt(1), $t1);
        self::assertTrue($themeB->id()->equals($question->themeId()));
        self::assertSame($t1, $question->updatedAt());
        self::assertCount(1, $question->pullDomainEvents());

        // 2. Only label changes
        $t2 = new \DateTimeImmutable('2026-01-03T10:00:00+00:00');
        $question->update($themeB, QuestionLabel::fromString('Updated label'), RoleTarget::ALL, false, DisplayOrder::fromInt(1), $t2);
        self::assertSame('Updated label', $question->label()->toString());
        self::assertSame($t2, $question->updatedAt());
        self::assertCount(1, $question->pullDomainEvents());

        // 3. Only roleTarget changes
        $t3 = new \DateTimeImmutable('2026-01-04T10:00:00+00:00');
        $question->update($themeB, QuestionLabel::fromString('Updated label'), RoleTarget::BACK, false, DisplayOrder::fromInt(1), $t3);
        self::assertSame(RoleTarget::BACK, $question->roleTarget());
        self::assertSame($t3, $question->updatedAt());
        self::assertCount(1, $question->pullDomainEvents());

        // 4. Only required changes
        $t4 = new \DateTimeImmutable('2026-01-05T10:00:00+00:00');
        $question->update($themeB, QuestionLabel::fromString('Updated label'), RoleTarget::BACK, true, DisplayOrder::fromInt(1), $t4);
        self::assertTrue($question->isRequired());
        self::assertSame($t4, $question->updatedAt());
        self::assertCount(1, $question->pullDomainEvents());

        // 5. Only displayOrder changes
        $t5 = new \DateTimeImmutable('2026-01-06T10:00:00+00:00');
        $question->update($themeB, QuestionLabel::fromString('Updated label'), RoleTarget::BACK, true, DisplayOrder::fromInt(2), $t5);
        self::assertSame(2, $question->displayOrder()->toInt());
        self::assertSame($t5, $question->updatedAt());
        self::assertCount(1, $question->pullDomainEvents());
    }

    public function testUpdateActivateAndDeactivateAreIdempotentWhenStateDoesNotChange(): void
    {
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $deactivatedAt = new \DateTimeImmutable('2026-01-02T10:00:00+00:00');
        $later = new \DateTimeImmutable('2026-01-03T10:00:00+00:00');

        $theme = QuestionTheme::create(ThemeId::generate(), ThemeName::fromString('Theme A'), DisplayOrder::fromInt(0), $createdAt);
        $question = Question::create(
            id: QuestionId::generate(),
            theme: $theme,
            label: QuestionLabel::fromString('Same label'),
            roleTarget: RoleTarget::ALL,
            required: true,
            displayOrder: DisplayOrder::fromInt(0),
            now: $createdAt,
        );
        $question->pullDomainEvents();

        // Idempotent update
        $question->update($theme, QuestionLabel::fromString('  Same label  '), RoleTarget::ALL, true, DisplayOrder::fromInt(0), $later);
        self::assertSame($createdAt, $question->updatedAt());
        self::assertSame([], $question->pullDomainEvents());

        // Idempotent activate when already ACTIVE
        $question->activate($later);
        self::assertSame($createdAt, $question->updatedAt());
        self::assertSame([], $question->pullDomainEvents());

        // Deactivate once, then deactivate again idempotently
        $question->deactivate($deactivatedAt);
        $question->pullDomainEvents();

        $question->deactivate($later);
        self::assertSame(QuestionStatus::INACTIVE, $question->status());
        self::assertSame($deactivatedAt, $question->updatedAt());
        self::assertSame([], $question->pullDomainEvents());
    }

    public function testQuestionDoesNotExposePhysicalDeletionMethods(): void
    {
        $reflection = new \ReflectionClass(Question::class);

        self::assertFalse($reflection->hasMethod('delete'));
        self::assertFalse($reflection->hasMethod('remove'));
        self::assertFalse($reflection->hasMethod('markAsDeleted'));
    }
}
