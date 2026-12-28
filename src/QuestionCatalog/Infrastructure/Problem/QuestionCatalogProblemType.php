<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Problem;

use App\Shared\Problem\ProblemTypeInterface;

enum QuestionCatalogProblemType: string implements ProblemTypeInterface
{
    case InvalidThemeId = 'invalid_theme_id';
    case InvalidQuestionId = 'invalid_question_id';
    case InvalidTemplateProfile = 'invalid_template_profile';
    case QuestionThemeNotFound = 'question_theme_not_found';
    case QuestionNotFound = 'question_not_found';
    case QuestionThemeNameAlreadyExists = 'question_theme_name_already_exists';
    case InvalidThemeName = 'invalid_theme_name';
    case InvalidQuestionLabel = 'invalid_question_label';
    case InvalidDisplayOrder = 'invalid_display_order';

    public function code(): string
    {
        return $this->value;
    }

    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    public function status(): int
    {
        return match ($this) {
            self::InvalidThemeId,
            self::InvalidQuestionId,
            self::InvalidTemplateProfile => 400,
            self::QuestionThemeNotFound,
            self::QuestionNotFound => 404,
            self::QuestionThemeNameAlreadyExists => 409,
            self::InvalidThemeName,
            self::InvalidQuestionLabel,
            self::InvalidDisplayOrder => 422,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::InvalidThemeId => 'Invalid Theme ID',
            self::InvalidQuestionId => 'Invalid Question ID',
            self::InvalidTemplateProfile => 'Invalid Template Profile',
            self::QuestionThemeNotFound => 'Question Theme Not Found',
            self::QuestionNotFound => 'Question Not Found',
            self::QuestionThemeNameAlreadyExists => 'Question Theme Name Already Exists',
            self::InvalidThemeName => 'Invalid Theme Name',
            self::InvalidQuestionLabel => 'Invalid Question Label',
            self::InvalidDisplayOrder => 'Invalid Display Order',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::InvalidThemeId => 'The provided question theme identifier is not a valid UUID.',
            self::InvalidQuestionId => 'The provided question identifier is not a valid UUID.',
            self::InvalidTemplateProfile => 'The provided template profile is not supported. Expected BACK or FRONT.',
            self::QuestionThemeNotFound => 'No question theme matches the provided identifier.',
            self::QuestionNotFound => 'No question matches the provided identifier.',
            self::QuestionThemeNameAlreadyExists => 'A question theme with this normalized name already exists.',
            self::InvalidThemeName => 'The provided question theme name is empty or exceeds the maximum length.',
            self::InvalidQuestionLabel => 'The provided question label is empty or exceeds the maximum length.',
            self::InvalidDisplayOrder => 'The provided display order must be greater than or equal to zero.',
        };
    }
}
