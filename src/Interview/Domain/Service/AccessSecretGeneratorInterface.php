<?php

declare(strict_types=1);

namespace App\Interview\Domain\Service;

interface AccessSecretGeneratorInterface
{
    /** @api */
    public function generateAccessToken(): string;

    /** @api */
    public function generateTemporaryPassword(): string;
}
