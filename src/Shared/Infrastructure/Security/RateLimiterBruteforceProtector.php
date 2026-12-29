<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Application\Security\BruteforceDecision;
use App\Shared\Application\Security\BruteforceProtectorInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final readonly class RateLimiterBruteforceProtector implements BruteforceProtectorInterface
{
    public function __construct(
        #[Target('interview_access_unlock_token_ip')]
        private RateLimiterFactoryInterface $tokenIpLimiter,
        #[Target('interview_access_unlock_ip')]
        private RateLimiterFactoryInterface $ipLimiter,
        private ClockInterface $clock,
    ) {
    }

    public function check(string $scopeKey, string $clientIp): BruteforceDecision
    {
        $tokenIpLimit = $this->tokenIpLimiter->create(self::tokenIpKey($scopeKey, $clientIp))->consume(0);
        $ipLimit = $this->ipLimiter->create(self::ipKey($clientIp))->consume(0);

        return $this->decide($tokenIpLimit, $ipLimit);
    }

    public function recordFailure(string $scopeKey, string $clientIp): BruteforceDecision
    {
        $tokenIpLimit = $this->tokenIpLimiter->create(self::tokenIpKey($scopeKey, $clientIp))->consume(1);
        $ipLimit = $this->ipLimiter->create(self::ipKey($clientIp))->consume(1);

        return $this->decide($tokenIpLimit, $ipLimit);
    }

    public function reset(string $scopeKey, string $clientIp): void
    {
        $this->tokenIpLimiter->create(self::tokenIpKey($scopeKey, $clientIp))->reset();
    }

    private function decide(RateLimit $tokenIpLimit, RateLimit $ipLimit): BruteforceDecision
    {
        $retryAfterAt = null;

        foreach ([$tokenIpLimit, $ipLimit] as $limit) {
            if (!$limit->isAccepted() || $limit->getRemainingTokens() <= 0) {
                $candidate = $limit->getRetryAfter()->setTimezone(new \DateTimeZone('UTC'));
                if (null === $retryAfterAt || $candidate > $retryAfterAt) {
                    $retryAfterAt = $candidate;
                }
            }
        }

        if (null === $retryAfterAt) {
            return BruteforceDecision::allow();
        }

        $now = $this->clock->now();
        $retryAfterSeconds = max(1, $retryAfterAt->getTimestamp() - $now->getTimestamp());

        return BruteforceDecision::block($retryAfterSeconds, $retryAfterAt);
    }

    private static function tokenIpKey(string $scopeKey, string $clientIp): string
    {
        return hash('sha256', $scopeKey."\0".$clientIp);
    }

    private static function ipKey(string $clientIp): string
    {
        return hash('sha256', $clientIp);
    }
}
