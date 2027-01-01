<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Domain\Entity;

use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Event\QuestionThemeVisibilityWasChanged;
use App\QuestionCatalog\Domain\Event\QuestionThemeWasCreated;
use App\QuestionCatalog\Domain\Event\QuestionThemeWasRenamed;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use PHPUnit\Framework\TestCase;

final class QuestionThemeTest extends TestCase
{
    public function testCreateRenameHideAndShowRaiseDomainEvents(): void
    {
        $id = ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01');
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $renamedAt = new \DateTimeImmutable('2026-01-02T10:00:00+00:00');
        $hiddenAt = new \DateTimeImmutable('2026-01-03T10:00:00+00:00');
        $shownAt = new \DateTimeImmutable('2026-01-04T10:00:00+00:00');

        $theme = QuestionTheme::create(
            id: $id,
            name: ThemeName::fromString('  Architecture   Backend  '),
            displayOrder: DisplayOrder::fromInt(2),
            now: $createdAt,
        );

        self::assertTrue($id->equals($theme->id()));
        self::assertSame('Architecture   Backend', $theme->name()->toString());
        self::assertSame('architecture backend', $theme->normalizedName());
        self::assertSame(ThemeStatus::VISIBLE, $theme->status());
        self::assertSame(2, $theme->displayOrder()->toInt());
        self::assertSame($createdAt, $theme->createdAt());
        self::assertSame($createdAt, $theme->updatedAt());
        self::assertTrue($theme->hasRecordedDomainEvents());

        $createdEvents = $theme->pullDomainEvents();
        self::assertCount(1, $createdEvents);
        self::assertInstanceOf(QuestionThemeWasCreated::class, $createdEvents[0]);
        self::assertSame('question_catalog.theme_created', QuestionThemeWasCreated::eventName());
        self::assertTrue($id->equals($createdEvents[0]->aggregateId));
        self::assertSame($createdAt, $createdEvents[0]->occurredOn);
        self::assertSame('Architecture   Backend', $createdEvents[0]->name);
        self::assertSame(2, $createdEvents[0]->displayOrder);
        self::assertFalse($theme->hasRecordedDomainEvents());

        // Rename and reorder
        $theme->rename(ThemeName::fromString('Architecture API'), DisplayOrder::fromInt(5), $renamedAt);
        self::assertSame('Architecture API', $theme->name()->toString());
        self::assertSame('architecture api', $theme->normalizedName());
        self::assertSame(5, $theme->displayOrder()->toInt());
        self::assertSame($createdAt, $theme->createdAt());
        self::assertSame($renamedAt, $theme->updatedAt());

        $renamedEvents = $theme->pullDomainEvents();
        self::assertCount(1, $renamedEvents);
        self::assertInstanceOf(QuestionThemeWasRenamed::class, $renamedEvents[0]);
        self::assertSame('question_catalog.theme_renamed', QuestionThemeWasRenamed::eventName());
        self::assertTrue($id->equals($renamedEvents[0]->aggregateId));
        self::assertSame($renamedAt, $renamedEvents[0]->occurredOn);
        self::assertSame('Architecture API', $renamedEvents[0]->name);
        self::assertSame(5, $renamedEvents[0]->displayOrder);

        // Hide
        $theme->hide($hiddenAt);
        self::assertSame(ThemeStatus::HIDDEN, $theme->status());
        self::assertSame($hiddenAt, $theme->updatedAt());

        $hiddenEvents = $theme->pullDomainEvents();
        self::assertCount(1, $hiddenEvents);
        self::assertInstanceOf(QuestionThemeVisibilityWasChanged::class, $hiddenEvents[0]);
        self::assertSame('question_catalog.theme_visibility_changed', QuestionThemeVisibilityWasChanged::eventName());
        self::assertSame('VISIBLE', $hiddenEvents[0]->previousStatus);
        self::assertSame('HIDDEN', $hiddenEvents[0]->newStatus);
        self::assertSame($hiddenAt, $hiddenEvents[0]->occurredOn);

        // Show
        $theme->show($shownAt);
        self::assertSame(ThemeStatus::VISIBLE, $theme->status());
        self::assertSame($shownAt, $theme->updatedAt());

        $shownEvents = $theme->pullDomainEvents();
        self::assertCount(1, $shownEvents);
        self::assertInstanceOf(QuestionThemeVisibilityWasChanged::class, $shownEvents[0]);
        self::assertSame('HIDDEN', $shownEvents[0]->previousStatus);
        self::assertSame('VISIBLE', $shownEvents[0]->newStatus);
        self::assertSame($shownAt, $shownEvents[0]->occurredOn);
    }

    public function testRenameRaisesEventWhenOnlyNameOrOnlyDisplayOrderChanges(): void
    {
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $t1 = new \DateTimeImmutable('2026-01-02T10:00:00+00:00');
        $t2 = new \DateTimeImmutable('2026-01-03T10:00:00+00:00');

        $theme = QuestionTheme::create(
            id: ThemeId::generate(),
            name: ThemeName::fromString('Testing'),
            displayOrder: DisplayOrder::fromInt(1),
            now: $createdAt,
        );
        $theme->pullDomainEvents();

        // Only name changes
        $theme->rename(ThemeName::fromString('Quality Assurance'), DisplayOrder::fromInt(1), $t1);
        self::assertSame('Quality Assurance', $theme->name()->toString());
        self::assertSame($t1, $theme->updatedAt());
        self::assertCount(1, $theme->pullDomainEvents());

        // Only displayOrder changes
        $theme->rename(ThemeName::fromString('Quality Assurance'), DisplayOrder::fromInt(4), $t2);
        self::assertSame(4, $theme->displayOrder()->toInt());
        self::assertSame($t2, $theme->updatedAt());
        self::assertCount(1, $theme->pullDomainEvents());

        // Case-only rename keeps normalizedName identical but updates name, updatedAt and raises event
        $t3 = new \DateTimeImmutable('2026-01-04T10:00:00+00:00');
        $theme->rename(ThemeName::fromString('QUALITY ASSURANCE'), DisplayOrder::fromInt(4), $t3);
        self::assertSame('QUALITY ASSURANCE', $theme->name()->toString());
        self::assertSame('quality assurance', $theme->normalizedName());
        self::assertSame($t3, $theme->updatedAt());
        $caseEvents = $theme->pullDomainEvents();
        self::assertCount(1, $caseEvents);
        self::assertInstanceOf(QuestionThemeWasRenamed::class, $caseEvents[0]);
        self::assertSame('QUALITY ASSURANCE', $caseEvents[0]->name);
    }

    public function testRenameHideAndShowAreIdempotentWhenStateDoesNotChange(): void
    {
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $hiddenAt = new \DateTimeImmutable('2026-01-02T10:00:00+00:00');
        $later = new \DateTimeImmutable('2026-01-03T10:00:00+00:00');

        $theme = QuestionTheme::create(
            id: ThemeId::generate(),
            name: ThemeName::fromString('Security'),
            displayOrder: DisplayOrder::fromInt(0),
            now: $createdAt,
        );
        $theme->pullDomainEvents();

        // Idempotent rename (with extra outer whitespace trimmed to same value)
        $theme->rename(ThemeName::fromString('  Security  '), DisplayOrder::fromInt(0), $later);
        self::assertSame($createdAt, $theme->updatedAt());
        self::assertSame([], $theme->pullDomainEvents());

        // Idempotent show when already VISIBLE
        $theme->show($later);
        self::assertSame($createdAt, $theme->updatedAt());
        self::assertSame([], $theme->pullDomainEvents());

        // Hide once, then hide again idempotently
        $theme->hide($hiddenAt);
        $theme->pullDomainEvents();

        $theme->hide($later);
        self::assertSame(ThemeStatus::HIDDEN, $theme->status());
        self::assertSame($hiddenAt, $theme->updatedAt());
        self::assertSame([], $theme->pullDomainEvents());
    }

    public function testQuestionThemeDoesNotExposePhysicalDeletionMethods(): void
    {
        $reflection = new \ReflectionClass(QuestionTheme::class);

        self::assertFalse($reflection->hasMethod('delete'));
        self::assertFalse($reflection->hasMethod('remove'));
        self::assertFalse($reflection->hasMethod('markAsDeleted'));
    }
}
