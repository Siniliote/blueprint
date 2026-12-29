<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

/** @api */
interface BruteforceProtectorInterface
{
    public function check(string $scopeKey, string $clientIp): BruteforceDecision;

    public function recordFailure(string $scopeKey, string $clientIp): BruteforceDecision;

    public function reset(string $scopeKey, string $clientIp): void;
}
