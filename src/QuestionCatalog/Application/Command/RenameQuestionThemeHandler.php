<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Command;

use App\QuestionCatalog\Domain\Exception\QuestionThemeNameAlreadyExistsException;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNotFoundException;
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
final readonly class RenameQuestionThemeHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionThemeRepository $themeRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RenameQuestionThemeCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Update),
            new QuestionCatalogResourceContext(),
        );

        $themeId = ThemeId::fromString($command->id);
        $theme = $this->themeRepository->findById($themeId);

        if (null === $theme) {
            throw QuestionThemeNotFoundException::withId($themeId);
        }

        $name = ThemeName::fromString($command->name);
        $displayOrder = DisplayOrder::fromInt($command->displayOrder);

        if ($this->themeRepository->existsByNormalizedNameExcludingId($name->normalized(), $themeId)) {
            throw QuestionThemeNameAlreadyExistsException::withName($name);
        }

        $theme->rename($name, $displayOrder, $this->clock->now());

        $this->themeRepository->save($theme);
    }
}
