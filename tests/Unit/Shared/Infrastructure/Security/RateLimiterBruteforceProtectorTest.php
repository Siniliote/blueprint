<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Infrastructure\Security\RateLimiterBruteforceProtector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Reservation;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class RateLimiterBruteforceProtectorTest extends TestCase
{
    public function testTokenIpThresholdBlocksOnFifthFailureAndResetsCleanly(): void
    {
        $tokenIpFactory = new RateLimiterFactory([
            'id' => 'interview_access_unlock_token_ip',
            'policy' => 'sliding_window',
            'limit' => 5,
            'interval' => '15 minutes',
        ], new InMemoryStorage());
        $ipFactory = new RateLimiterFactory([
            'id' => 'interview_access_unlock_ip',
            'policy' => 'sliding_window',
            'limit' => 20,
            'interval' => '15 minutes',
        ], new InMemoryStorage());

        $protector = new RateLimiterBruteforceProtector(
            $tokenIpFactory,
            $ipFactory,
            new MockClock(),
        );

        // Initial check without consuming tokens stays allowed
        self::assertTrue($protector->check('token-hash-1', '192.0.2.10')->allowed);
        self::assertTrue($protector->check('token-hash-1', '192.0.2.10')->allowed);

        // First 4 failures stay allowed (remaining tokens: 4, 3, 2, 1)
        for ($i = 1; $i <= 4; ++$i) {
            self::assertTrue($protector->recordFailure('token-hash-1', '192.0.2.10')->allowed);
            self::assertTrue($protector->check('token-hash-1', '192.0.2.10')->allowed);
        }

        // 5th failure reaches threshold -> blocked with retryAfterSeconds >= 1
        $fifth = $protector->recordFailure('token-hash-1', '192.0.2.10');
        self::assertFalse($fifth->allowed);
        self::assertGreaterThanOrEqual(1, $fifth->retryAfterSeconds);
        self::assertNotNull($fifth->retryAfterAt);
        self::assertSame('UTC', $fifth->retryAfterAt->getTimezone()->getName());

        // Subsequent check() without consuming stays blocked
        $checked = $protector->check('token-hash-1', '192.0.2.10');
        self::assertFalse($checked->allowed);
        self::assertGreaterThanOrEqual(1, $checked->retryAfterSeconds);

        // Another token from same IP is still allowed (global IP limit is 20)
        self::assertTrue($protector->check('token-hash-2', '192.0.2.10')->allowed);

        // Reset clears (scopeKey, clientIp) counter
        $protector->reset('token-hash-1', '192.0.2.10');
        self::assertTrue($protector->check('token-hash-1', '192.0.2.10')->allowed);
    }

    public function testGlobalIpThresholdBlocksAcrossDifferentTokens(): void
    {
        $tokenIpFactory = new RateLimiterFactory([
            'id' => 'interview_access_unlock_token_ip',
            'policy' => 'sliding_window',
            'limit' => 5,
            'interval' => '15 minutes',
        ], new InMemoryStorage());
        $ipFactory = new RateLimiterFactory([
            'id' => 'interview_access_unlock_ip',
            'policy' => 'sliding_window',
            'limit' => 3,
            'interval' => '15 minutes',
        ], new InMemoryStorage());

        $protector = new RateLimiterBruteforceProtector(
            $tokenIpFactory,
            $ipFactory,
            new MockClock(),
        );

        self::assertTrue($protector->recordFailure('token-a', '2001:db8::1')->allowed);
        self::assertTrue($protector->recordFailure('token-b', '2001:db8::1')->allowed);

        // 3rd failure across distinct tokens hits the IP limit
        $blocked = $protector->recordFailure('token-c', '2001:db8::1');
        self::assertFalse($blocked->allowed);
        self::assertGreaterThanOrEqual(1, $blocked->retryAfterSeconds);

        // Fresh token from same IP is blocked on check()
        self::assertFalse($protector->check('token-d', '2001:db8::1')->allowed);

        // Different IP remains allowed
        self::assertTrue($protector->check('token-d', '2001:db8::2')->allowed);
    }

    public function testSelectsLatestRetryAfterNormalizedToUtcAndClampsMinimumOneSecond(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T12:00:00+00:00');
        $earlier = new \DateTimeImmutable('2026-03-01T14:02:00+02:00'); // 12:02:00 UTC (+120s)
        $later = new \DateTimeImmutable('2026-03-01T14:05:30+02:00');   // 12:05:30 UTC (+330s)

        $protector = new RateLimiterBruteforceProtector(
            $this->createStubFactory(new RateLimit(0, $earlier, false, 5)),
            $this->createStubFactory(new RateLimit(0, $later, false, 20)),
            new MockClock($now),
        );

        $decision = $protector->check('scope', '192.0.2.1');
        self::assertFalse($decision->allowed);
        self::assertSame(330, $decision->retryAfterSeconds);
        self::assertSame('UTC', $decision->retryAfterAt?->getTimezone()->getName());
        self::assertSame('2026-03-01T12:05:30+00:00', $decision->retryAfterAt->format(\DateTimeInterface::ATOM));

        // Past/equal retryAfter clamps to at least 1 second
        $clampedProtector = new RateLimiterBruteforceProtector(
            $this->createStubFactory(new RateLimit(0, $now->modify('-5 seconds'), false, 5)),
            $this->createStubFactory(new RateLimit(10, $now, true, 20)),
            new MockClock($now),
        );

        $clampedDecision = $clampedProtector->check('scope', '192.0.2.1');
        self::assertFalse($clampedDecision->allowed);
        self::assertSame(1, $clampedDecision->retryAfterSeconds);

        // Rejected rate limit with remainingTokens > 0 must still block (!isAccepted branch)
        $rejectedWithRemainingProtector = new RateLimiterBruteforceProtector(
            $this->createStubFactory(new RateLimit(3, $now->modify('+45 seconds'), false, 5)),
            $this->createStubFactory(new RateLimit(15, $now, true, 20)),
            new MockClock($now),
        );

        $rejectedDecision = $rejectedWithRemainingProtector->check('scope', '192.0.2.1');
        self::assertFalse($rejectedDecision->allowed);
        self::assertSame(45, $rejectedDecision->retryAfterSeconds);
    }

    private function createStubFactory(RateLimit $rateLimit): RateLimiterFactoryInterface
    {
        return new class($rateLimit) implements RateLimiterFactoryInterface {
            public function __construct(private readonly RateLimit $rateLimit)
            {
            }

            public function create(?string $key = null): LimiterInterface
            {
                return new class($this->rateLimit) implements LimiterInterface {
                    public function __construct(private readonly RateLimit $rateLimit)
                    {
                    }

                    public function reserve(int $tokens = 1, ?float $maxTime = null): Reservation
                    {
                        return new Reservation(0.0, $this->rateLimit);
                    }

                    public function consume(int $tokens = 1): RateLimit
                    {
                        return $this->rateLimit;
                    }

                    public function reset(): void
                    {
                    }
                };
            }
        };
    }
}
