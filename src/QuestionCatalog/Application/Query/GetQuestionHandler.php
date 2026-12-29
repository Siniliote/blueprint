<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionView;
use App\QuestionCatalog\Domain\Exception\QuestionNotFoundException;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class GetQuestionHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionFinderInterface $questionFinder,
    ) {
    }

    public function __invoke(GetQuestionQuery $query): QuestionView
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(QuestionCatalogPermissionNode::Question, Action::Read),
            new QuestionCatalogResourceContext(),
        );

        $questionId = QuestionId::fromString($query->id);
        $question = $this->questionFinder->findById($questionId);

        if (null === $question) {
            throw QuestionNotFoundException::withId($questionId);
        }

        return $question;
    }
}
