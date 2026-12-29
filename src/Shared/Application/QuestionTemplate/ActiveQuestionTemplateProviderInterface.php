<?php

declare(strict_types=1);

namespace App\Shared\Application\QuestionTemplate;

/** @api */
interface ActiveQuestionTemplateProviderInterface
{
    public function captureForProfile(ActiveTemplateProfile $profile): FrozenRoleTemplate;
}
