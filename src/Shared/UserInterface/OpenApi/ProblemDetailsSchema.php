<?php

declare(strict_types=1);

namespace App\Shared\UserInterface\OpenApi;

use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * Reusable OpenAPI schema representing an RFC 9457 Problem Details payload.
 */
#[When(env: 'dev')]
#[When(env: 'test')]
#[OA\Schema(
    schema: 'ProblemDetails',
    title: 'ProblemDetails',
    description: 'RFC 9457 Problem Details error response with required machine-readable code.',
    required: ['type', 'title', 'status', 'code', 'instance'],
)]
final readonly class ProblemDetailsSchema
{
    /**
     * @param list<array{pointer: string, detail: string, code?: string}>|null $errors
     */
    public function __construct(
        #[OA\Property(type: 'string', format: 'uri', example: 'https://localhost/problems/validation-failed')]
        public string $type,
        #[OA\Property(type: 'string', example: 'Validation Failed')]
        public string $title,
        #[OA\Property(type: 'integer', example: 422)]
        public int $status,
        #[OA\Property(type: 'string', example: 'validation_failed')]
        public string $code,
        #[OA\Property(type: 'string', format: 'uri', example: 'urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a')]
        public string $instance,
        #[OA\Property(type: 'string', nullable: true, example: 'One or more fields failed validation.')]
        public ?string $detail = null,
        #[OA\Property(
            type: 'array',
            nullable: true,
            items: new OA\Items(
                type: 'object',
                required: ['pointer', 'detail'],
                properties: [
                    new OA\Property(property: 'pointer', type: 'string', example: '/email'),
                    new OA\Property(property: 'detail', type: 'string', example: 'This value is not a valid email address.'),
                    new OA\Property(property: 'code', type: 'string', nullable: true, example: 'invalid_email'),
                ],
            ),
        )]
        public ?array $errors = null,
    ) {
    }
}
