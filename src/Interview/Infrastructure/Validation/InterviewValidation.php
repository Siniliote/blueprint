<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Validation;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use Symfony\Component\Validator\Attribute\ExtendsValidationFor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Declares Symfony Validator constraints for the Interview domain entity
 * without coupling the Domain layer to symfony/validator.
 *
 * @api
 */
#[ExtendsValidationFor(Interview::class)]
abstract class InterviewValidation
{
    #[Assert\NotNull]
    public ?Collaborator $collaborator = null;

    #[Assert\NotNull]
    #[Assert\Length(min: 1, max: InterviewPeriod::MAX_LENGTH)]
    public ?InterviewPeriod $period = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: InterviewPeriod::NORMALIZED_MAX_LENGTH)]
    public string $normalizedPeriod = '';
}
