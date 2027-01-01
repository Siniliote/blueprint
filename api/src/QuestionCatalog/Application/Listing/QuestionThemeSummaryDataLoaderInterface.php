<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Listing;

use App\QuestionCatalog\Application\DTO\QuestionThemeSummary;
use App\Shared\Application\DataLoader\DataLoaderInterface;

/**
 * @extends DataLoaderInterface<string, QuestionThemeSummary>
 */
interface QuestionThemeSummaryDataLoaderInterface extends DataLoaderInterface
{
}
