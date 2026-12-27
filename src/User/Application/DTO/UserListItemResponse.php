<?php

declare(strict_types=1);

namespace App\User\Application\DTO;

use App\User\Domain\Entity\User;

/** @api */
final readonly class UserListItemResponse
{
    public function __construct(
        public string $id,
        public string $email,
        public string $emailDomain,
        public string $firstName,
        public string $lastName,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(User $user, UserMetadata $metadata): self
    {
        $utc = new \DateTimeZone('UTC');

        return new self(
            id: $user->id()->toString(),
            email: $user->email()->toString(),
            emailDomain: $metadata->emailDomain,
            firstName: $user->firstName(),
            lastName: $user->lastName(),
            createdAt: $user->createdAt()->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            updatedAt: $user->updatedAt()->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
