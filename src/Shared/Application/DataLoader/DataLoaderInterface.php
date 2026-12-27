<?php

declare(strict_types=1);

namespace App\Shared\Application\DataLoader;

/**
 * @api
 *
 * @template TKey of int|string
 * @template TValue
 */
interface DataLoaderInterface
{
    /**
     * @param list<TKey> $ids
     */
    public function preload(array $ids): void;

    /**
     * @param TKey $id
     *
     * @return TValue
     */
    public function resolve(int|string $id): mixed;
}
