<?php

declare(strict_types=1);

namespace App\User\UserInterface\Http\Payload;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchUsersQueryPayload
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $searchText = null,
        #[Assert\DateTime(format: \DateTimeInterface::ATOM)]
        public ?string $createdFrom = null,
        #[Assert\DateTime(format: \DateTimeInterface::ATOM)]
        public ?string $createdTo = null,
    ) {
    }
}
