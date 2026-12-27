<?php

declare(strict_types=1);

namespace App\Shared\Application\Pagination;

use App\Shared\Domain\Pagination\PaginatedResult;

/**
 * @template T
 */
final readonly class PaginatedResponse
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        public int $total,
    ) {
    }

    /**
     * @template TSource
     * @template TTarget
     *
     * @param PaginatedResult<TSource>   $result
     * @param callable(TSource): TTarget $mapper
     *
     * @return self<TTarget>
     */
    public static function from(PaginatedResult $result, callable $mapper): self
    {
        return new self(
            items: array_map($mapper, $result->items),
            total: $result->total,
        );
    }
}
