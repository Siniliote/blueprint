<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;

interface TemplatePreviewFinderInterface
{
    /**
     * Returns active questions belonging to visible themes matching the target profile
     * (ALL + profile), sorted deterministically by theme.display_order ASC, theme.id ASC,
     * question.display_order ASC, question.id ASC.
     *
     * @return list<TemplateQuestionSnapshot>
     */
    public function findActiveQuestionsForProfile(TemplateProfile $profile): array;
}
