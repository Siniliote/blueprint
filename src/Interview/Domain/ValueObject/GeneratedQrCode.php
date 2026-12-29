<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

/** @api */
final readonly class GeneratedQrCode
{
    public function __construct(
        #[\SensitiveParameter]
        public string $svg,
        #[\SensitiveParameter]
        public string $dataUri,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [
            'svg' => '[REDACTED]',
            'dataUri' => '[REDACTED]',
        ];
    }
}
