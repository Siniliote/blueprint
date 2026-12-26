<?php

declare(strict_types=1);

namespace App\Shared\Application\Query;

/**
 * @api
 *
 * @template TItem
 */
final readonly class PaginatedView
{
    /**
     * @param list<TItem> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {
    }
}
