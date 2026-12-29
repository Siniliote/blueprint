<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

/**
 * Optional capability for a ProblemResolverInterface that attaches HTTP response headers
 * (such as Retry-After on 429 Too Many Requests) to the resolved RFC 9457 response.
 *
 * @api
 */
interface HttpHeadersAwareProblemInterface
{
    /**
     * @return array<string, string>
     */
    public function resolveHeaders(\Throwable $throwable): array;
}
