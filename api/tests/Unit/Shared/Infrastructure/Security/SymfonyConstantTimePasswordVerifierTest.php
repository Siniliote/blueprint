<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Infrastructure\Security\SymfonyConstantTimePasswordVerifier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

final class SymfonyConstantTimePasswordVerifierTest extends TestCase
{
    public function testVerifiesValidAndInvalidPasswordsWithRealHasher(): void
    {
        $factory = new PasswordHasherFactory([
            SymfonyConstantTimePasswordVerifier::HASHER_NAME => ['algorithm' => 'bcrypt', 'cost' => 4],
        ]);
        $hash = $factory->getPasswordHasher(SymfonyConstantTimePasswordVerifier::HASHER_NAME)->hash('Secret-Pass-123!');

        $verifier = new SymfonyConstantTimePasswordVerifier($factory);

        self::assertTrue($verifier->verify($hash, 'Secret-Pass-123!'));
        self::assertFalse($verifier->verify($hash, 'Wrong-Pass-123!'));
        self::assertFalse($verifier->verify(null, 'Secret-Pass-123!'));
        self::assertFalse($verifier->verify('', 'Secret-Pass-123!'));
    }

    public function testAlwaysExecutesDummyVerificationWhenHashIsNullOrEmptyAndReusesDummyHash(): void
    {
        $hasher = new class implements PasswordHasherInterface {
            public int $hashCalls = 0;

            public int $verifyCalls = 0;

            /** @var list<string> */
            public array $verifiedHashes = [];

            public function hash(#[\SensitiveParameter] string $plainPassword): string
            {
                ++$this->hashCalls;

                return 'dummy-hash-'.$this->hashCalls;
            }

            public function verify(string $hashedPassword, #[\SensitiveParameter] string $plainPassword): bool
            {
                ++$this->verifyCalls;
                $this->verifiedHashes[] = $hashedPassword;

                return true;
            }

            public function needsRehash(string $hashedPassword): bool
            {
                return false;
            }
        };

        $factory = new class($hasher) implements PasswordHasherFactoryInterface {
            public function __construct(private readonly PasswordHasherInterface $hasher)
            {
            }

            public function getPasswordHasher(string|object $user): PasswordHasherInterface
            {
                return $this->hasher;
            }
        };

        $verifier = new SymfonyConstantTimePasswordVerifier($factory);

        // Even though the stub hasher returns true on verify(), null/empty hashes MUST always return false
        self::assertFalse($verifier->verify(null, 'constant-time-dummy-password'));
        self::assertFalse($verifier->verify('', 'constant-time-dummy-password'));

        self::assertSame(1, $hasher->hashCalls);
        self::assertSame(2, $hasher->verifyCalls);
        self::assertSame(['dummy-hash-1', 'dummy-hash-1'], $hasher->verifiedHashes);
    }
}
