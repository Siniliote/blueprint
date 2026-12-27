<?php

declare(strict_types=1);

namespace App\Shared\Domain\Pagination;

final readonly class Page
{
    public const int MIN_LIMIT = 1;
    public const int MAX_LIMIT = 100;
    public const int DEFAULT_LIMIT = 20;

    public int $number;
    public int $limit;

    public function __construct(
        int $number = 1,
        int $limit = self::DEFAULT_LIMIT,
    ) {
        $this->number = max(1, $number);
        $this->limit = min(self::MAX_LIMIT, max(self::MIN_LIMIT, $limit));
    }

    public function offset(): int
    {
        return ($this->number - 1) * $this->limit;
    }
}
