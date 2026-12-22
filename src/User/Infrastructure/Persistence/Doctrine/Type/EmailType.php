<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectStringType;
use App\User\Domain\ValueObject\Email;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectStringType<Email>
 */
#[AsDbalType(name: self::NAME)]
final class EmailType extends AbstractValueObjectStringType
{
    public const string NAME = 'email';

    protected function getValueObjectClass(): string
    {
        return Email::class;
    }

    protected function getDefaultLength(): int
    {
        return Email::MAX_LENGTH;
    }
}
