<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Security;

use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class HmacAccessTokenHasher implements AccessTokenHasherInterface
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    public function hash(#[\SensitiveParameter] string $plainToken): AccessTokenHash
    {
        return AccessTokenHash::fromString(hash_hmac('sha256', $plainToken, $this->secret));
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['secret' => '[REDACTED]'];
    }
}
