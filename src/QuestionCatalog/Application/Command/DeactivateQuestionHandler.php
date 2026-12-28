<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Command;

use App\QuestionCatalog\Domain\Exception\QuestionNotFoundException;
use App\QuestionCatalog\Domain\Repository\QuestionRepository;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DeactivateQuestionHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionRepository $questionRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(DeactivateQuestionCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(QuestionCatalogPermissionNode::Question, Action::Update),
            new QuestionCatalogResourceContext(),
        );

        $questionId = QuestionId::fromString($command->id);
        $question = $this->questionRepository->findById($questionId);
        if (null === $question) {
            throw QuestionNotFoundException::withId($questionId);
        }

        $question->deactivate($this->clock->now());

        $this->questionRepository->save($question);
    }
}
