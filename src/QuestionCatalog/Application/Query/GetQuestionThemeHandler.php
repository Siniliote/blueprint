<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNotFoundException;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class GetQuestionThemeHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionThemeFinderInterface $themeFinder,
    ) {
    }

    public function __invoke(GetQuestionThemeQuery $query): QuestionThemeView
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Read),
            new QuestionCatalogResourceContext(),
        );

        $themeId = ThemeId::fromString($query->id);
        $theme = $this->themeFinder->findById($themeId);

        if (null === $theme) {
            throw QuestionThemeNotFoundException::withId($themeId);
        }

        return $theme;
    }
}
