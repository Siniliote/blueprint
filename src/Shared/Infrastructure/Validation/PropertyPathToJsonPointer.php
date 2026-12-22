<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Validation;

/**
 * Converts a Symfony Validator property path (e.g. "lines[0].quantity")
 * into an RFC 6901 JSON Pointer (e.g. "/lines/0/quantity").
 */
final readonly class PropertyPathToJsonPointer
{
    public function convert(string $propertyPath): string
    {
        $trimmed = trim($propertyPath);

        if ('' === $trimmed) {
            return '/';
        }

        // Convert bracket notation (e.g. lines[0].quantity or [0].name) into dot-separated segments
        $normalized = (string) preg_replace('/\[([^\]]+)\]/', '.$1', $trimmed);
        $segments = array_values(array_filter(
            explode('.', $normalized),
            static fn (string $segment): bool => '' !== $segment,
        ));

        if ([] === $segments) {
            return '/';
        }

        $escaped = array_map(
            static fn (string $segment): string => str_replace(['~', '/'], ['~0', '~1'], $segment),
            $segments,
        );

        return '/'.implode('/', $escaped);
    }
}
