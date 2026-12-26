<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Validation;

use App\User\Domain\Entity\User;
use Symfony\Component\Validator\Attribute\ExtendsValidationFor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Declares Symfony Validator constraints for the User domain entity
 * without coupling the Domain layer to symfony/validator.
 *
 * @api
 */
#[ExtendsValidationFor(User::class)]
abstract class UserValidation
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $firstName = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $lastName = '';
}
