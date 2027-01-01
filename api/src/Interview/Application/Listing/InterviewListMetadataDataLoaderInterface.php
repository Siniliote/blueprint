<?php

declare(strict_types=1);

namespace App\Interview\Application\Listing;

use App\Interview\Application\DTO\InterviewListMetadata;
use App\Shared\Application\DataLoader\DataLoaderInterface;

/**
 * @extends DataLoaderInterface<string, InterviewListMetadata>
 */
interface InterviewListMetadataDataLoaderInterface extends DataLoaderInterface
{
}
