<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use App\Interview\Domain\ValueObject\InterviewPeriod;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class OpenInterviewPayload
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Uuid]
        public string $collaboratorId,
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Length(max: InterviewPeriod::MAX_LENGTH, normalizer: 'mb_trim')]
        public string $period,
    ) {
    }
}
