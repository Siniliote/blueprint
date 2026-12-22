<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Validation;

use App\Shared\Problem\ValidationError;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Type;
use Symfony\Component\Validator\ConstraintViolationListInterface;

final readonly class ViolationsToErrorsMapper
{
    private const array CODE_MAP = [
        NotBlank::IS_BLANK_ERROR => 'not_blank',
        NotNull::IS_NULL_ERROR => 'not_null',
        Email::INVALID_FORMAT_ERROR => 'invalid_email',
        Length::TOO_SHORT_ERROR => 'too_short',
        Length::TOO_LONG_ERROR => 'too_long',
        Type::INVALID_TYPE_ERROR => 'invalid_type',
    ];

    public function __construct(
        private PropertyPathToJsonPointer $pointerConverter,
    ) {
    }

    /**
     * @return list<ValidationError>
     */
    public function map(ConstraintViolationListInterface $violations): array
    {
        $errors = [];

        foreach ($violations as $violation) {
            $rawCode = $violation->getCode();
            $code = null !== $rawCode ? (self::CODE_MAP[$rawCode] ?? $rawCode) : null;

            $errors[] = new ValidationError(
                pointer: $this->pointerConverter->convert($violation->getPropertyPath()),
                detail: (string) $violation->getMessage(),
                code: $code,
            );
        }

        return $errors;
    }
}
