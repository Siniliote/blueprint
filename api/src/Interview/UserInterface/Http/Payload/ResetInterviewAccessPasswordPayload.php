<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use App\Interview\Domain\ValueObject\AccessPassword;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ResetInterviewAccessPasswordPayload
{
    public function __construct(
        #[\SensitiveParameter]
        #[Assert\NotBlank(allowNull: true, normalizer: 'mb_trim')]
        #[Assert\Length(min: AccessPassword::MIN_LENGTH, max: AccessPassword::MAX_LENGTH)]
        public ?string $password = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'password' => null !== $this->password ? '[REDACTED]' : null,
        ];
    }
}
