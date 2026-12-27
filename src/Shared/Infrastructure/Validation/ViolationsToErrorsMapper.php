<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Validation;

use App\Shared\Problem\ValidationError;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Type;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Constraints\Uuid;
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
        Uuid::INVALID_CHARACTERS_ERROR => 'invalid_uuid',
        Uuid::INVALID_HYPHEN_PLACEMENT_ERROR => 'invalid_uuid',
        Uuid::INVALID_VARIANT_ERROR => 'invalid_uuid',
        Uuid::INVALID_VERSION_ERROR => 'invalid_uuid',
        Uuid::TOO_LONG_ERROR => 'invalid_uuid',
        Uuid::TOO_SHORT_ERROR => 'invalid_uuid',
        Choice::NO_SUCH_CHOICE_ERROR => 'invalid_choice',
        Range::TOO_LOW_ERROR => 'too_low',
        Range::TOO_HIGH_ERROR => 'too_high',
        Range::NOT_IN_RANGE_ERROR => 'out_of_range',
        Regex::REGEX_FAILED_ERROR => 'invalid_format',
        Url::INVALID_URL_ERROR => 'invalid_url',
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
            $code = null !== $rawCode ? (self::CODE_MAP[$rawCode] ?? 'validation_error') : null;

            $errors[] = new ValidationError(
                pointer: $this->pointerConverter->convert($violation->getPropertyPath()),
                detail: (string) $violation->getMessage(),
                code: $code,
            );
        }

        return $errors;
    }
}
