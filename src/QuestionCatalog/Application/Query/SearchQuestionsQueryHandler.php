<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionListItemResponse;
use App\QuestionCatalog\Application\Listing\QuestionThemeSummaryDataLoaderInterface;
use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Listing\QuestionListProviderInterface;
use App\QuestionCatalog\Domain\Listing\QuestionSearchCriteria;
use App\QuestionCatalog\Domain\Listing\QuestionSortField;
use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Pagination\PaginatedResponse;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class SearchQuestionsQueryHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private QuestionListProviderInterface $questionListProvider,
        private QuestionThemeSummaryDataLoaderInterface $themeSummaryDataLoader,
    ) {
    }

    /**
     * @return PaginatedResponse<QuestionListItemResponse>
     */
    public function __invoke(SearchQuestionsQuery $query): PaginatedResponse
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(QuestionCatalogPermissionNode::Question, Action::Read),
            new QuestionCatalogResourceContext(),
        );

        $actorRoleScope = $query->actor->scopes->get(ActorRoleScope::class);

        $criteria = new QuestionSearchCriteria(
            searchText: self::normalizeSearchText($query->searchText),
            roleTarget: self::parseRoleTarget($query->roleTarget),
            themeId: null !== $query->themeId ? ThemeId::fromString($query->themeId) : null,
            status: self::parseQuestionStatus($query->status),
            required: $query->required,
            leadAccess: $actorRoleScope?->isLead() ?? false,
        );
        $page = new Page($query->page, $query->limit);
        $sort = Sort::fromScalars(QuestionSortField::class, $query->sorting, $query->orderBy);

        $result = $this->questionListProvider->search($criteria, $page, $sort);

        $themeIds = array_values(array_unique(array_map(
            static fn (Question $question): string => $question->themeId()->toString(),
            $result->items,
        )));
        $this->themeSummaryDataLoader->preload($themeIds);

        return PaginatedResponse::from(
            $result,
            fn (Question $question): QuestionListItemResponse => QuestionListItemResponse::fromEntity(
                $question,
                $this->themeSummaryDataLoader->resolve($question->themeId()->toString()),
            ),
        );
    }

    private static function normalizeSearchText(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $trimmed = mb_trim($value);

        return '' === $trimmed ? null : $trimmed;
    }

    private static function parseRoleTarget(?string $value): ?RoleTarget
    {
        if (null === $value) {
            return null;
        }

        $resolved = RoleTarget::tryFrom($value);
        if (null === $resolved) {
            throw new \InvalidArgumentException(sprintf('Invalid role target "%s".', $value));
        }

        return $resolved;
    }

    private static function parseQuestionStatus(?string $value): ?QuestionStatus
    {
        if (null === $value) {
            return null;
        }

        $resolved = QuestionStatus::tryFrom($value);
        if (null === $resolved) {
            throw new \InvalidArgumentException(sprintf('Invalid question status "%s".', $value));
        }

        return $resolved;
    }
}
