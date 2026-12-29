<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateCollaboratorAnswerPayload
{
    public const int MAX_LENGTH = 10_000;

    public function __construct(
        #[Assert\Length(max: self::MAX_LENGTH)]
        public ?string $answer = null,
    ) {
    }
}
