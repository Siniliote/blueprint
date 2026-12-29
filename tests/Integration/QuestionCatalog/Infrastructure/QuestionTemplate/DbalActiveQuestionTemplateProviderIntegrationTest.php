<?php

declare(strict_types=1);

namespace App\Tests\Integration\QuestionCatalog\Infrastructure\QuestionTemplate;

use App\QuestionCatalog\Application\Query\TemplatePreviewFinderInterface;
use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\QuestionCatalog\Infrastructure\QuestionTemplate\DbalActiveQuestionTemplateProvider;
use App\Shared\Application\QuestionTemplate\ActiveTemplateProfile;
use App\Shared\Application\QuestionTemplate\FrozenTemplateQuestion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

final class DbalActiveQuestionTemplateProviderIntegrationTest extends KernelTestCase
{
    public function testDbalAdapterCapturesActiveQuestionsByProfileFromRealDatabase(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $previewFinder = $container->get(TemplatePreviewFinderInterface::class);
        $provider = new DbalActiveQuestionTemplateProvider(
            $previewFinder,
            new MockClock('2026-03-01T14:30:00+02:00'),
        );

        $em = $container->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');

        $visibleTheme = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5001'),
            ThemeName::fromString('Architecture'),
            DisplayOrder::fromInt(1),
            $now,
        );
        $hiddenTheme = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5002'),
            ThemeName::fromString('Hidden Theme'),
            DisplayOrder::fromInt(0),
            $now,
        );
        $hiddenTheme->hide($now);

        $qAll = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5011'),
            $visibleTheme,
            QuestionLabel::fromString('General engineering question'),
            RoleTarget::ALL,
            true,
            DisplayOrder::fromInt(1),
            $now,
        );
        $qBack = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5012'),
            $visibleTheme,
            QuestionLabel::fromString('Backend question'),
            RoleTarget::BACK,
            false,
            DisplayOrder::fromInt(2),
            $now,
        );
        $qFront = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5013'),
            $visibleTheme,
            QuestionLabel::fromString('Frontend question'),
            RoleTarget::FRONT,
            true,
            DisplayOrder::fromInt(3),
            $now,
        );
        $qInactive = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5014'),
            $visibleTheme,
            QuestionLabel::fromString('Inactive question'),
            RoleTarget::ALL,
            true,
            DisplayOrder::fromInt(0),
            $now,
        );
        $qInactive->deactivate($now);
        $qHidden = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5015'),
            $hiddenTheme,
            QuestionLabel::fromString('Hidden theme question'),
            RoleTarget::ALL,
            true,
            DisplayOrder::fromInt(0),
            $now,
        );

        foreach ([$visibleTheme, $hiddenTheme, $qAll, $qBack, $qFront, $qInactive, $qHidden] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $em->clear();

        $backTemplate = $provider->captureForProfile(ActiveTemplateProfile::BACK);
        self::assertSame(ActiveTemplateProfile::BACK, $backTemplate->profile);
        self::assertSame('UTC', $backTemplate->capturedAt->getTimezone()->getName());
        self::assertSame('2026-03-01T12:30:00+00:00', $backTemplate->capturedAt->format(\DateTimeInterface::ATOM));
        self::assertSame(2, $backTemplate->totalQuestions());
        self::assertSame(
            ['General engineering question', 'Backend question'],
            array_map(static fn (FrozenTemplateQuestion $q): string => $q->label, $backTemplate->questions),
        );

        $frontTemplate = $provider->captureForProfile(ActiveTemplateProfile::FRONT);
        self::assertSame(ActiveTemplateProfile::FRONT, $frontTemplate->profile);
        self::assertSame(2, $frontTemplate->totalQuestions());
        self::assertSame(
            ['General engineering question', 'Frontend question'],
            array_map(static fn (FrozenTemplateQuestion $q): string => $q->label, $frontTemplate->questions),
        );
    }
}
