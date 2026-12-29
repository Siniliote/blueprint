<?php

declare(strict_types=1);

namespace App\Interview\Domain\Service;

interface AccessUrlBuilderInterface
{
    /** @api */
    public function build(
        #[\SensitiveParameter]
        string $plainAccessToken,
    ): string;
}
