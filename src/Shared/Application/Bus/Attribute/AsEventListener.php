<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus\Attribute;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsEventListener
{
    public function __construct(
        public int $priority = 0,
        public ?string $fromTransport = null,
    ) {
    }
}
