<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use App\Interview\Domain\ValueObject\AccessPassword;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RegenerateInterviewAccessPayload
{
    public function __construct(
        #[\SensitiveParameter]
        #[Assert\NotBlank(allowNull: true, normalizer: 'mb_trim')]
        #[Assert\Length(min: AccessPassword::MIN_LENGTH, max: AccessPassword::MAX_LENGTH)]
        public ?string $password = null,
        #[Assert\NotBlank(allowNull: true, normalizer: 'mb_trim')]
        #[Assert\DateTime(format: \DateTimeInterface::ATOM)]
        public ?string $expiresAt = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'password' => null !== $this->password ? '[REDACTED]' : null,
            'expiresAt' => $this->expiresAt,
        ];
    }
}
