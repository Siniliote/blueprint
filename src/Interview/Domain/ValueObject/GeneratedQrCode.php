<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

/** @api */
final readonly class GeneratedQrCode
{
    public function __construct(
        public string $svg,
        public string $dataUri,
    ) {
    }
}
