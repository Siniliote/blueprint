<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\UnlockedSessionMetadataView;
use App\Shared\Application\Bus\Query;

/**
 * @api
 *
 * @implements Query<UnlockedSessionMetadataView>
 */
final readonly class GetUnlockedSessionMetadataQuery implements Query
{
    public function __construct(
        public string $sessionId,
    ) {
    }
}
