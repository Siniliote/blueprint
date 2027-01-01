<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ListCollaboratorsQueryPayload
{
    public function __construct(
        #[Assert\Choice(choices: ['true', 'false'])]
        public ?string $active = null,
    ) {
    }
}
