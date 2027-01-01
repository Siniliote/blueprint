<?php

declare(strict_types=1);

namespace App\Shared\Domain\Pagination;

/**
 * @template TField of \BackedEnum
 */
final readonly class Sort
{
    /**
     * @param TField $field
     */
    public function __construct(
        public \BackedEnum $field,
        public SortDirection $direction = SortDirection::ASC,
    ) {
    }

    /**
     * @template TEnum of \BackedEnum
     *
     * @param class-string<TEnum> $enumClass
     *
     * @return self<TEnum>|null
     */
    public static function fromScalars(
        string $enumClass,
        ?string $field,
        ?string $direction = null,
    ): ?self {
        if (null === $field || '' === trim($field)) {
            return null;
        }

        $resolvedField = $enumClass::tryFrom(trim($field));
        if (null === $resolvedField) {
            throw new \InvalidArgumentException(sprintf('Unknown sort field "%s" for %s.', $field, $enumClass));
        }

        if (null === $direction || '' === trim($direction)) {
            $resolvedDirection = SortDirection::ASC;
        } else {
            $resolvedDirection = SortDirection::tryFrom(strtolower(trim($direction)));
            if (null === $resolvedDirection) {
                throw new \InvalidArgumentException(sprintf('Unknown sort direction "%s".', $direction));
            }
        }

        return new self($resolvedField, $resolvedDirection);
    }
}
