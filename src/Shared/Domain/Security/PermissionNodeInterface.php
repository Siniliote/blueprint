<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

/**
 * Contract implemented by each Bounded Context's string-backed permission node enum.
 */
interface PermissionNodeInterface extends \BackedEnum
{
    /**
     * @return non-empty-string
     */
    public function value(): string;
}
