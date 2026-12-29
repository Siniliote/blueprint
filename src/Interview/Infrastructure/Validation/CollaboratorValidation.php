<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Validation;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\ValueObject\CollaboratorName;
use Symfony\Component\Validator\Attribute\ExtendsValidationFor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Declares Symfony Validator constraints for the Collaborator domain entity
 * without coupling the Domain layer to symfony/validator.
 *
 * @api
 */
#[ExtendsValidationFor(Collaborator::class)]
abstract class CollaboratorValidation
{
    #[Assert\NotNull]
    #[Assert\Length(min: 1, max: CollaboratorName::MAX_LENGTH)]
    public ?CollaboratorName $displayName = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: CollaboratorName::NORMALIZED_MAX_LENGTH)]
    public string $normalizedName = '';
}
