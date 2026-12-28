<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Validation;

use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use Symfony\Component\Validator\Attribute\ExtendsValidationFor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Declares Symfony Validator constraints for the QuestionTheme domain entity
 * without coupling the Domain layer to symfony/validator.
 *
 * @api
 */
#[ExtendsValidationFor(QuestionTheme::class)]
abstract class QuestionThemeValidation
{
    #[Assert\NotNull]
    #[Assert\Length(min: 1, max: ThemeName::MAX_LENGTH)]
    public ?ThemeName $name = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: ThemeName::NORMALIZED_MAX_LENGTH)]
    public string $normalizedName = '';

    #[Assert\GreaterThanOrEqual(0)]
    public int $displayOrder = 0;
}
