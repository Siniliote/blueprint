<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Command;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNotFoundException;
use App\QuestionCatalog\Domain\Repository\QuestionRepository;
use App\QuestionCatalog\Domain\Repository\QuestionThemeRepository;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateQuestionHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionThemeRepository $themeRepository,
        private QuestionRepository $questionRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateQuestionCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(QuestionCatalogPermissionNode::Question, Action::Create),
            new QuestionCatalogResourceContext(),
        );

        $questionId = QuestionId::fromString($command->id);
        $themeId = ThemeId::fromString($command->themeId);
        $label = QuestionLabel::fromString($command->label);
        $displayOrder = DisplayOrder::fromInt($command->displayOrder);

        $theme = $this->themeRepository->findById($themeId);
        if (null === $theme) {
            throw QuestionThemeNotFoundException::withId($themeId);
        }

        $question = Question::create(
            id: $questionId,
            theme: $theme,
            label: $label,
            roleTarget: $command->roleTarget,
            required: $command->required,
            displayOrder: $displayOrder,
            now: $this->clock->now(),
        );

        $this->questionRepository->save($question);
    }
}
