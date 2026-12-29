<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class ListQuestionThemesHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionThemeFinderInterface $themeFinder,
    ) {
    }

    /**
     * @return list<QuestionThemeView>
     */
    public function __invoke(ListQuestionThemesQuery $query): array
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Read),
            new QuestionCatalogResourceContext(),
        );

        return $this->themeFinder->findAll($query->status);
    }
}
