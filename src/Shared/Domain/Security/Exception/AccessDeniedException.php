<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security\Exception;

use App\Shared\Domain\Security\Decision;

final class AccessDeniedException extends \RuntimeException
{
    public function __construct(
        /** @api */
        public readonly Decision $decision,
        string $message = 'Access denied.',
    ) {
        parent::__construct($message);
    }

    public static function fromDecision(Decision $decision): self
    {
        return new self(
            decision: $decision,
            message: sprintf('Access denied (%s: %s).', $decision->axis->value, $decision->reason),
        );
    }
}
