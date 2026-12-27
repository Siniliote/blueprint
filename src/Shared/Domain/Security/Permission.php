<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

final readonly class Permission
{
    public function __construct(
        public PermissionNodeInterface $node,
        public Action $action,
    ) {
    }

    /**
     * @return non-empty-string
     */
    public function key(): string
    {
        return sprintf('%s:%s', $this->node->value(), $this->action->value);
    }

    public function equals(self $other): bool
    {
        return $this->node === $other->node
            && $this->action === $other->action;
    }
}
