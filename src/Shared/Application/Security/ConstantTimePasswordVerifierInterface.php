<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

/** @api */
interface ConstantTimePasswordVerifierInterface
{
    public function verify(?string $passwordHash, #[\SensitiveParameter] string $plainPassword): bool;
}
