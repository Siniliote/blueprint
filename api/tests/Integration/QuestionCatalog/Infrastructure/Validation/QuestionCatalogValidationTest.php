<?php

declare(strict_types=1);

namespace App\Tests\Integration\QuestionCatalog\Infrastructure\Validation;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class QuestionCatalogValidationTest extends KernelTestCase
{
    public function testExtendsValidationForValidatesQuestionThemeAndQuestionEntities(): void
    {
        self::bootKernel();

        $validator = self::getContainer()->get(ValidatorInterface::class);
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');

        $theme = QuestionTheme::create(
            ThemeId::generate(),
            ThemeName::fromString('Architecture'),
            DisplayOrder::fromInt(1),
            $now,
        );
        self::assertCount(0, $validator->validate($theme));

        $question = Question::create(
            QuestionId::generate(),
            $theme,
            QuestionLabel::fromString('Explain CQRS'),
            RoleTarget::BACK,
            true,
            DisplayOrder::fromInt(0),
            $now,
        );
        self::assertCount(0, $validator->validate($question));

        // Corrupt private fields via reflection to verify #[ExtendsValidationFor] rules fire (including min: 1 on name/label)
        $themeRef = new \ReflectionClass(QuestionTheme::class);
        $themeRef->getProperty('name')->setValue($theme, ThemeName::fromPersistence(''));
        $themeRef->getProperty('normalizedName')->setValue($theme, '');
        $themeRef->getProperty('displayOrder')->setValue($theme, -1);

        $themeViolations = $validator->validate($theme);
        self::assertCount(3, $themeViolations);
        self::assertSame('name', $themeViolations->get(0)->getPropertyPath());
        self::assertSame('normalizedName', $themeViolations->get(1)->getPropertyPath());
        self::assertSame('displayOrder', $themeViolations->get(2)->getPropertyPath());

        $questionRef = new \ReflectionClass(Question::class);
        $questionRef->getProperty('label')->setValue($question, QuestionLabel::fromPersistence(''));
        $questionRef->getProperty('displayOrder')->setValue($question, -5);

        $questionViolations = $validator->validate($question);
        self::assertCount(2, $questionViolations);
        self::assertSame('label', $questionViolations->get(0)->getPropertyPath());
        self::assertSame('displayOrder', $questionViolations->get(1)->getPropertyPath());
    }

    public function testEntityValidationListenerRejectsInvalidEntitiesOnDoctrineFlush(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');

        $invalidTheme = QuestionTheme::create(
            ThemeId::generate(),
            ThemeName::fromString('Broken Theme'),
            DisplayOrder::fromInt(0),
            $now,
        );
        (new \ReflectionClass(QuestionTheme::class))
            ->getProperty('displayOrder')
            ->setValue($invalidTheme, -1);

        try {
            $em->persist($invalidTheme);
            $em->flush();
            self::fail('Expected ValidationFailedException to be thrown on prePersist.');
        } catch (ValidationFailedException $exception) {
            self::assertCount(1, $exception->getViolations());
            self::assertSame('displayOrder', $exception->getViolations()->get(0)->getPropertyPath());
        }
    }
}
