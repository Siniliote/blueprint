<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security\Fixture;

use App\Shared\Domain\Security\SecurityScopeInterface;

final readonly class TenantSecurityScope implements SecurityScopeInterface
{
    public function __construct(
        public string $tenantId,
    ) {
    }
}
