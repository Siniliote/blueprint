<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

/** @api */
final readonly class CollaboratorView
{
    public function __construct(
        public string $id,
        public string $displayName,
        public string $profile,
        public bool $active,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }
}
