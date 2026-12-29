<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateCollaboratorPayload
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Length(max: CollaboratorName::MAX_LENGTH, normalizer: 'mb_trim')]
        public string $displayName,
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [CollaboratorProfile::class, 'values'])]
        public string $profile,
    ) {
    }
}
