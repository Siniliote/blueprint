<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InvalidAccessExpirationException extends \DomainException
{
    public static function mustBeInFuture(\DateTimeImmutable $expiresAt, \DateTimeImmutable $now): self
    {
        $utc = new \DateTimeZone('UTC');

        return new self(sprintf(
            'Access expiration "%s" must be strictly in the future (after "%s").',
            $expiresAt->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            $now->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        ));
    }
}
