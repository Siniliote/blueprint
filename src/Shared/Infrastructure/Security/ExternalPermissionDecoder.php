<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionCatalog;
use App\Shared\Domain\Security\PermissionSet;
use Psr\Log\LoggerInterface;

/**
 * Anti-corruption layer decoding external permission strings ("<node>:<action>") into typed Domain permissions.
 *
 * Unknown or malformed codes are ignored (fail-closed) and logged.
 */
final readonly class ExternalPermissionDecoder
{
    public function __construct(
        private PermissionCatalog $catalog,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function decodeHeader(?string $rawHeader): PermissionSet
    {
        if (null === $rawHeader || '' === trim($rawHeader)) {
            return PermissionSet::empty();
        }

        return $this->decodeCodes(explode(',', $rawHeader));
    }

    /**
     * @param iterable<string> $codes
     */
    public function decodeCodes(iterable $codes): PermissionSet
    {
        $permissions = [];

        foreach ($codes as $rawCode) {
            $code = trim($rawCode);
            if ('' === $code) {
                continue;
            }

            $permission = $this->decodeSingle($code);
            if (null !== $permission) {
                $permissions[] = $permission;
            }
        }

        return PermissionSet::fromList($permissions);
    }

    private function decodeSingle(string $code): ?Permission
    {
        $parts = explode(':', $code, 2);
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            $this->logger?->warning('Ignoring malformed external permission code.', [
                'code' => $code,
            ]);

            return null;
        }

        $node = $this->catalog->findNode($parts[0]);
        $action = Action::tryFrom($parts[1]);

        if (null === $node || null === $action) {
            $this->logger?->warning('Ignoring unknown external permission code.', [
                'code' => $code,
                'node' => $parts[0],
                'action' => $parts[1],
            ]);

            return null;
        }

        return new Permission($node, $action);
    }
}
