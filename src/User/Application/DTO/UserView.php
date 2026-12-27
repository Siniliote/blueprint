<?php

declare(strict_types=1);

namespace App\User\Application\DTO;

/** @api */
final readonly class UserView
{
    public function __construct(
        public string $id,
        public string $email,
        public string $firstName,
        public string $lastName,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }
}
