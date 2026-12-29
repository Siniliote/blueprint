<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Command;

use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNameAlreadyExistsException;
use App\QuestionCatalog\Domain\Repository\QuestionThemeRepository;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateQuestionThemeHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionThemeRepository $themeRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateQuestionThemeCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Create),
            new QuestionCatalogResourceContext(),
        );

        $id = ThemeId::fromString($command->id);
        $name = ThemeName::fromString($command->name);
        $displayOrder = DisplayOrder::fromInt($command->displayOrder);

        if ($this->themeRepository->existsByNormalizedName($name->normalized())) {
            throw QuestionThemeNameAlreadyExistsException::withName($name);
        }

        $theme = QuestionTheme::create(
            id: $id,
            name: $name,
            displayOrder: $displayOrder,
            now: $this->clock->now(),
        );

        $this->themeRepository->save($theme);
    }
}
