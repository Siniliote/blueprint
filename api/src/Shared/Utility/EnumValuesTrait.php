<?php

declare(strict_types=1);

namespace App\Shared\Utility;

/**
 * Exposes backed enum values as a list, usable with Symfony Assert\Choice callbacks.
 */
trait EnumValuesTrait
{
    /**
     * @return list<value-of<self>>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
