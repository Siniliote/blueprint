<?php

declare(strict_types=1);

namespace App\User\Application\Listing;

use App\Shared\Application\DataLoader\DataLoaderInterface;
use App\User\Application\DTO\UserMetadata;

/**
 * @extends DataLoaderInterface<string, UserMetadata>
 */
interface UserMetadataDataLoaderInterface extends DataLoaderInterface
{
}
