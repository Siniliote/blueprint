<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Infrastructure\Id;

use App\QuestionCatalog\Infrastructure\Id\SymfonyQuestionCatalogIdGenerator;
use PHPUnit\Framework\TestCase;

final class SymfonyQuestionCatalogIdGeneratorTest extends TestCase
{
    public function testGeneratesDistinctThemeAndQuestionIds(): void
    {
        $generator = new SymfonyQuestionCatalogIdGenerator();

        $themeId1 = $generator->nextThemeId();
        $themeId2 = $generator->nextThemeId();
        $questionId1 = $generator->nextQuestionId();
        $questionId2 = $generator->nextQuestionId();

        self::assertFalse($themeId1->equals($themeId2));
        self::assertFalse($questionId1->equals($questionId2));
    }
}
