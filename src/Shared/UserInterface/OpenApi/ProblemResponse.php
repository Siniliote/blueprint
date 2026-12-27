<?php

declare(strict_types=1);

namespace App\Shared\UserInterface\OpenApi;

use App\Shared\Problem\ProblemDetails;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Reusable OpenAPI response attribute for RFC 9457 Problem Details errors.
 *
 * @api
 */
#[Exclude]
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class ProblemResponse extends OA\Response
{
    public function __construct(
        int $status,
        string $description,
    ) {
        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\MediaType(
                mediaType: ProblemDetails::CONTENT_TYPE,
                schema: new OA\Schema(ref: new Model(type: ProblemDetailsSchema::class)),
            ),
        );
    }
}
