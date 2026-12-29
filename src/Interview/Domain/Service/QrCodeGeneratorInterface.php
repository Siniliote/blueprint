<?php

declare(strict_types=1);

namespace App\Interview\Domain\Service;

use App\Interview\Domain\ValueObject\GeneratedQrCode;

interface QrCodeGeneratorInterface
{
    /** @api */
    public function generate(
        #[\SensitiveParameter]
        string $content,
    ): GeneratedQrCode;
}
