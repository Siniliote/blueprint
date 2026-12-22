<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Problem\ProblemDetails;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class ProblemDetailsNormalizer implements NormalizerInterface
{
    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof ProblemDetails);

        return $data->toArray();
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof ProblemDetails;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            ProblemDetails::class => true,
        ];
    }
}
