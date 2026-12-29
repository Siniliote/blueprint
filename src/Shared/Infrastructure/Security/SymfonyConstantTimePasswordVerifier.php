<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Application\Security\ConstantTimePasswordVerifierInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final class SymfonyConstantTimePasswordVerifier implements ConstantTimePasswordVerifierInterface
{
    public const string HASHER_NAME = 'interview_access';

    /**
     * Process-wide dummy hash generated with the active password hasher (no request or user state).
     */
    private ?string $dummyHash = null;

    public function __construct(
        private readonly PasswordHasherFactoryInterface $passwordHasherFactory,
    ) {
    }

    public function verify(?string $passwordHash, #[\SensitiveParameter] string $plainPassword): bool
    {
        $hasher = $this->passwordHasherFactory->getPasswordHasher(self::HASHER_NAME);

        if (null === $passwordHash || '' === $passwordHash) {
            $this->dummyHash ??= $hasher->hash('constant-time-dummy-password');
            $hasher->verify($this->dummyHash, $plainPassword);

            return false;
        }

        return $hasher->verify($passwordHash, $plainPassword);
    }
}
