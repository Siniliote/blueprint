<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Security;

use App\Interview\Domain\Service\AccessSecretGeneratorInterface;

final readonly class CryptoAccessSecretGenerator implements AccessSecretGeneratorInterface
{
    private const int TOKEN_BYTES = 32;
    private const int TEMPORARY_PASSWORD_LENGTH = 16;
    private const string PASSWORD_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    public function generateAccessToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
    }

    public function generateTemporaryPassword(): string
    {
        $maxIndex = \strlen(self::PASSWORD_ALPHABET) - 1;
        $password = '';

        for ($i = 0; $i < self::TEMPORARY_PASSWORD_LENGTH; ++$i) {
            $password .= self::PASSWORD_ALPHABET[random_int(0, $maxIndex)];
        }

        return $password;
    }
}
