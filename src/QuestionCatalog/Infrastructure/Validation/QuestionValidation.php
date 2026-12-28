<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Validation;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use Symfony\Component\Validator\Attribute\ExtendsValidationFor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Declares Symfony Validator constraints for the Question domain entity
 * without coupling the Domain layer to symfony/validator.
 *
 * @api
 */
#[ExtendsValidationFor(Question::class)]
abstract class QuestionValidation
{
    #[Assert\NotNull]
    public ?QuestionTheme $theme = null;

    #[Assert\NotNull]
    #[Assert\Length(min: 1, max: QuestionLabel::MAX_LENGTH)]
    public ?QuestionLabel $label = null;

    #[Assert\GreaterThanOrEqual(0)]
    public int $displayOrder = 0;
}
