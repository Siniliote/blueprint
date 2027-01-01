<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UnlockInterviewAccessPayload
{
    public function __construct(
        #[\SensitiveParameter]
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        public string $password,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [
            'password' => '[REDACTED]',
        ];
    }
}
