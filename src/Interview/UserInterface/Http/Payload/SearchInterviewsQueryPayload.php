<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchInterviewsQueryPayload
{
    public function __construct(
        #[Assert\NotBlank(allowNull: true, normalizer: 'mb_trim')]
        #[Assert\Uuid]
        public ?string $collaboratorId = null,
        #[Assert\Choice(callback: [CollaboratorProfile::class, 'values'])]
        public ?string $profile = null,
        #[Assert\Length(max: InterviewPeriod::MAX_LENGTH)]
        public ?string $period = null,
        #[Assert\Choice(callback: [InterviewStatus::class, 'values'])]
        public ?string $status = null,
        #[Assert\Choice(callback: [InterviewAccessStatus::class, 'values'])]
        public ?string $accessStatus = null,
    ) {
    }
}
