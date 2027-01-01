<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\SecurityScopeInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;

/**
 * Infrastructure extension point for decoding server-side SecurityScope instances from an authenticated HTTP request.
 */
#[AutoconfigureTag('app.security_scope_decoder')]
interface SecurityScopeDecoderInterface
{
    public function decode(Request $request): ?SecurityScopeInterface;
}
