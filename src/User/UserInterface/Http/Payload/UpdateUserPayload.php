<?php

declare(strict_types=1);

namespace App\User\UserInterface\Http\Payload;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateUserPayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public string $email,
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $firstName,
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $lastName,
    ) {
    }
}
