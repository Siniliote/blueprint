<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\Security;

use App\Interview\Domain\ValueObject\AccessPassword;
use App\Interview\Infrastructure\Security\ConfiguredAccessUrlBuilder;
use App\Interview\Infrastructure\Security\CryptoAccessSecretGenerator;
use App\Interview\Infrastructure\Security\HmacAccessTokenHasher;
use App\Interview\Infrastructure\Security\SymfonyAccessPasswordHasher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\PasswordHasher\Hasher\PlaintextPasswordHasher;

final class InterviewAccessSecurityServicesTest extends TestCase
{
    public function testHmacAccessTokenHasherIsDeterministicAndKeyedBySecret(): void
    {
        $hasher1 = new HmacAccessTokenHasher('secret-key-a');
        $hasher2 = new HmacAccessTokenHasher('secret-key-b');

        $hash1a = $hasher1->hash('plain-token-1');
        $hash1b = $hasher1->hash('plain-token-1');
        $hashDifferentToken = $hasher1->hash('plain-token-2');
        $hashDifferentSecret = $hasher2->hash('plain-token-1');

        self::assertSame(hash_hmac('sha256', 'plain-token-1', 'secret-key-a'), $hash1a->toString());
        self::assertTrue($hash1a->equals($hash1b));
        self::assertFalse($hash1a->equals($hashDifferentToken));
        self::assertFalse($hash1a->equals($hashDifferentSecret));
        self::assertSame(['secret' => '[REDACTED]'], $hasher1->__debugInfo());
        self::assertStringNotContainsString('secret-key-a', json_encode($hasher1->__debugInfo(), \JSON_THROW_ON_ERROR));
    }

    public function testCryptoAccessSecretGeneratorProducesHighEntropyUrlSafeTokensAndValidPasswords(): void
    {
        $generator = new CryptoAccessSecretGenerator();

        $token1 = $generator->generateAccessToken();
        $token2 = $generator->generateAccessToken();
        self::assertNotSame($token1, $token2);
        // 32 random bytes base64url-encoded without padding = 43 chars
        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $token1);
        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $token2);

        $password1 = $generator->generateTemporaryPassword();
        $password2 = $generator->generateTemporaryPassword();
        self::assertNotSame($password1, $password2);
        self::assertSame(16, \strlen($password1));
        self::assertMatchesRegularExpression('/\A[ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789]{16}\z/', $password1);
        self::assertTrue(AccessPassword::create($password1)->isSuccess());
    }

    public function testConfiguredAccessUrlBuilderTrimsTrailingSlashesAndEncodesToken(): void
    {
        $builder = new ConfiguredAccessUrlBuilder('https://app.example.test/interview-access///');

        self::assertSame(
            'https://app.example.test/interview-access/abc_123-XYZ',
            $builder->build('abc_123-XYZ'),
        );
        self::assertSame(
            'https://app.example.test/interview-access/a%2Fb%3Fc%3D1',
            $builder->build('a/b?c=1'),
        );
    }

    public function testSymfonyAccessPasswordHasherUsesConfiguredNamedHasher(): void
    {
        $factory = new PasswordHasherFactory([
            SymfonyAccessPasswordHasher::HASHER_NAME => new PlaintextPasswordHasher(),
        ]);
        $hasher = new SymfonyAccessPasswordHasher($factory);

        $password = AccessPassword::fromString('StrongPass123!');
        $hashed = $hasher->hash($password);

        self::assertTrue($factory->getPasswordHasher(SymfonyAccessPasswordHasher::HASHER_NAME)->verify($hashed, 'StrongPass123!'));
    }
}
