<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Security;

use App\Shared\Application\Security\BruteforceDecision;
use PHPUnit\Framework\TestCase;

final class BruteforceDecisionTest extends TestCase
{
    public function testAllowCreatesAllowedDecisionWithZeroRetryAfter(): void
    {
        $decision = BruteforceDecision::allow();

        self::assertTrue($decision->allowed);
        self::assertSame(0, $decision->retryAfterSeconds);
        self::assertNull($decision->retryAfterAt);
    }

    public function testBlockClampsRetryAfterSecondsToAtLeastOne(): void
    {
        $retryAt = new \DateTimeImmutable('2026-03-01T12:15:00+00:00');
        $blocked = BruteforceDecision::block(42, $retryAt);

        self::assertFalse($blocked->allowed);
        self::assertSame(42, $blocked->retryAfterSeconds);
        self::assertSame($retryAt, $blocked->retryAfterAt);

        $clampedZero = BruteforceDecision::block(0);
        self::assertFalse($clampedZero->allowed);
        self::assertSame(1, $clampedZero->retryAfterSeconds);
        self::assertNull($clampedZero->retryAfterAt);

        $clampedNegative = BruteforceDecision::block(-10);
        self::assertFalse($clampedNegative->allowed);
        self::assertSame(1, $clampedNegative->retryAfterSeconds);
    }
}
