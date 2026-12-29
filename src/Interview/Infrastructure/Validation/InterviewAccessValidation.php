<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Validation;

use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use Symfony\Component\Validator\Attribute\ExtendsValidationFor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Declares Symfony Validator constraints for the InterviewAccess domain entity
 * without coupling the Domain layer to symfony/validator.
 *
 * @api
 */
#[ExtendsValidationFor(InterviewAccess::class)]
abstract class InterviewAccessValidation
{
    #[Assert\NotNull]
    public ?Interview $interview = null;

    #[Assert\NotNull]
    #[Assert\Length(exactly: AccessTokenHash::LENGTH)]
    public ?AccessTokenHash $tokenHash = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $passwordHash = '';

    #[Assert\GreaterThanOrEqual(1)]
    public int $credentialVersion = 1;
}
