<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class TooManyUnlockAttemptsException extends \DomainException
{
    public readonly int $retryAfterSeconds;

    public function __construct(
        int $retryAfterSeconds,
        ?string $message = null,
    ) {
        $this->retryAfterSeconds = max(1, $retryAfterSeconds);

        parent::__construct($message ?? sprintf(
            'Too many unlock attempts. Retry after %d seconds.',
            $this->retryAfterSeconds,
        ));
    }

    public static function retryAfter(int $retryAfterSeconds): self
    {
        return new self($retryAfterSeconds);
    }
}
