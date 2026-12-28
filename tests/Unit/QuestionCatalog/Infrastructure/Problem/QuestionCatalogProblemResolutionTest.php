<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Infrastructure\Problem;

use App\QuestionCatalog\Domain\Exception\InvalidDisplayOrderException;
use App\QuestionCatalog\Domain\Exception\InvalidQuestionIdException;
use App\QuestionCatalog\Domain\Exception\InvalidQuestionLabelException;
use App\QuestionCatalog\Domain\Exception\InvalidTemplateProfileException;
use App\QuestionCatalog\Domain\Exception\InvalidThemeIdException;
use App\QuestionCatalog\Domain\Exception\InvalidThemeNameException;
use App\QuestionCatalog\Domain\Exception\QuestionNotFoundException;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNameAlreadyExistsException;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNotFoundException;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\QuestionCatalog\Infrastructure\Problem\QuestionCatalogProblemType;
use App\QuestionCatalog\Infrastructure\Problem\QuestionCatalogProblemTypeProvider;
use App\QuestionCatalog\Infrastructure\Resolver\QuestionCatalogDomainExceptionResolver;
use App\Shared\Problem\ProblemTypeCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuestionCatalogProblemResolutionTest extends TestCase
{
    public function testProviderExposesAllNineProblemTypes(): void
    {
        $provider = new QuestionCatalogProblemTypeProvider();
        $types = $provider->provide();

        self::assertCount(9, $types);
        self::assertSame(QuestionCatalogProblemType::cases(), $types);
    }

    #[DataProvider('provideAllDomainExceptions')]
    public function testResolverMapsEveryQuestionCatalogDomainException(
        \Throwable $exception,
        QuestionCatalogProblemType $expectedType,
        int $expectedStatus,
        string $expectedSlug,
        string $expectedCode,
        string $expectedTitle,
    ): void {
        $catalog = new ProblemTypeCatalog('https://api.example.test', [new QuestionCatalogProblemTypeProvider()]);
        $resolver = new QuestionCatalogDomainExceptionResolver($catalog);

        self::assertSame($expectedStatus, $expectedType->status());
        self::assertSame($expectedSlug, $expectedType->slug());
        self::assertSame($expectedCode, $expectedType->code());
        self::assertSame($expectedTitle, $expectedType->title());
        self::assertNotSame('', $expectedType->description());

        self::assertTrue($resolver->supports($exception));

        $instance = 'urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';
        $problem = $resolver->resolve($exception, $instance);

        self::assertSame('https://api.example.test/problems/'.$expectedSlug, $problem->type);
        self::assertSame($expectedTitle, $problem->title);
        self::assertSame($expectedStatus, $problem->status);
        self::assertSame($expectedCode, $problem->code);
        self::assertSame($exception->getMessage(), $problem->detail);
        self::assertSame($instance, $problem->instance);
    }

    /**
     * @return iterable<string, array{\Throwable, QuestionCatalogProblemType, int, string, string, string}>
     */
    public static function provideAllDomainExceptions(): iterable
    {
        yield 'InvalidThemeIdException' => [
            InvalidThemeIdException::fromString('bad-theme-id'),
            QuestionCatalogProblemType::InvalidThemeId,
            400,
            'invalid-theme-id',
            'invalid_theme_id',
            'Invalid Theme ID',
        ];

        yield 'InvalidQuestionIdException' => [
            InvalidQuestionIdException::fromString('bad-question-id'),
            QuestionCatalogProblemType::InvalidQuestionId,
            400,
            'invalid-question-id',
            'invalid_question_id',
            'Invalid Question ID',
        ];

        yield 'InvalidTemplateProfileException' => [
            InvalidTemplateProfileException::fromString('ALL'),
            QuestionCatalogProblemType::InvalidTemplateProfile,
            400,
            'invalid-template-profile',
            'invalid_template_profile',
            'Invalid Template Profile',
        ];

        yield 'QuestionThemeNotFoundException' => [
            QuestionThemeNotFoundException::withId(ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01')),
            QuestionCatalogProblemType::QuestionThemeNotFound,
            404,
            'question-theme-not-found',
            'question_theme_not_found',
            'Question Theme Not Found',
        ];

        yield 'QuestionNotFoundException' => [
            QuestionNotFoundException::withId(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02')),
            QuestionCatalogProblemType::QuestionNotFound,
            404,
            'question-not-found',
            'question_not_found',
            'Question Not Found',
        ];

        yield 'QuestionThemeNameAlreadyExistsException' => [
            QuestionThemeNameAlreadyExistsException::withName(ThemeName::fromString('Architecture')),
            QuestionCatalogProblemType::QuestionThemeNameAlreadyExists,
            409,
            'question-theme-name-already-exists',
            'question_theme_name_already_exists',
            'Question Theme Name Already Exists',
        ];

        yield 'InvalidThemeNameException' => [
            InvalidThemeNameException::empty(),
            QuestionCatalogProblemType::InvalidThemeName,
            422,
            'invalid-theme-name',
            'invalid_theme_name',
            'Invalid Theme Name',
        ];

        yield 'InvalidQuestionLabelException' => [
            InvalidQuestionLabelException::empty(),
            QuestionCatalogProblemType::InvalidQuestionLabel,
            422,
            'invalid-question-label',
            'invalid_question_label',
            'Invalid Question Label',
        ];

        yield 'InvalidDisplayOrderException' => [
            InvalidDisplayOrderException::negative(-3),
            QuestionCatalogProblemType::InvalidDisplayOrder,
            422,
            'invalid-display-order',
            'invalid_display_order',
            'Invalid Display Order',
        ];
    }

    public function testResolverDoesNotSupportUnhandledExceptions(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.test', [new QuestionCatalogProblemTypeProvider()]);
        $resolver = new QuestionCatalogDomainExceptionResolver($catalog);

        self::assertFalse($resolver->supports(new \RuntimeException('boom')));
        self::assertFalse($resolver->supports(new \DomainException('generic')));
        self::assertFalse($resolver->supports(new \InvalidArgumentException('invalid')));
    }
}
