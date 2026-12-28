<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Resolver;

use App\QuestionCatalog\Domain\Exception\InvalidDisplayOrderException;
use App\QuestionCatalog\Domain\Exception\InvalidQuestionIdException;
use App\QuestionCatalog\Domain\Exception\InvalidQuestionLabelException;
use App\QuestionCatalog\Domain\Exception\InvalidTemplateProfileException;
use App\QuestionCatalog\Domain\Exception\InvalidThemeIdException;
use App\QuestionCatalog\Domain\Exception\InvalidThemeNameException;
use App\QuestionCatalog\Domain\Exception\QuestionNotFoundException;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNameAlreadyExistsException;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNotFoundException;
use App\QuestionCatalog\Infrastructure\Problem\QuestionCatalogProblemType;
use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 85)]
final readonly class QuestionCatalogDomainExceptionResolver implements ProblemResolverInterface
{
    /** @var array<class-string<\Throwable>, QuestionCatalogProblemType> */
    private const array EXCEPTION_MAP = [
        InvalidThemeIdException::class => QuestionCatalogProblemType::InvalidThemeId,
        InvalidQuestionIdException::class => QuestionCatalogProblemType::InvalidQuestionId,
        InvalidTemplateProfileException::class => QuestionCatalogProblemType::InvalidTemplateProfile,
        QuestionThemeNotFoundException::class => QuestionCatalogProblemType::QuestionThemeNotFound,
        QuestionNotFoundException::class => QuestionCatalogProblemType::QuestionNotFound,
        QuestionThemeNameAlreadyExistsException::class => QuestionCatalogProblemType::QuestionThemeNameAlreadyExists,
        InvalidThemeNameException::class => QuestionCatalogProblemType::InvalidThemeName,
        InvalidQuestionLabelException::class => QuestionCatalogProblemType::InvalidQuestionLabel,
        InvalidDisplayOrderException::class => QuestionCatalogProblemType::InvalidDisplayOrder,
    ];

    public function __construct(
        private ProblemTypeCatalog $catalog,
    ) {
    }

    public function supports(\Throwable $throwable): bool
    {
        return isset(self::EXCEPTION_MAP[$throwable::class]);
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        $type = self::EXCEPTION_MAP[$throwable::class];

        return new ProblemDetails(
            type: $this->catalog->typeUri($type),
            title: $type->title(),
            status: $type->status(),
            code: $type->code(),
            detail: $throwable->getMessage(),
            instance: $instance,
        );
    }
}
