<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Pagination\PaginatedResponse;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\Sort;
use App\User\Application\DTO\UserListItemResponse;
use App\User\Application\Listing\UserMetadataDataLoaderInterface;
use App\User\Domain\Entity\User;
use App\User\Domain\Listing\UserListProviderInterface;
use App\User\Domain\Listing\UserSearchCriteria;
use App\User\Domain\Listing\UserSortField;
use App\User\Domain\Security\EmailDomainScope;

#[AsQueryHandler]
final readonly class SearchUsersQueryHandler
{
    public function __construct(
        private UserListProviderInterface $userListProvider,
        private UserMetadataDataLoaderInterface $metadataDataLoader,
    ) {
    }

    /**
     * @return PaginatedResponse<UserListItemResponse>
     */
    public function __invoke(SearchUsersQuery $query): PaginatedResponse
    {
        $emailDomainScope = $query->subject->scopes->get(EmailDomainScope::class);

        // 1. Convert scalar inputs & server-side security subject into Domain value objects
        $criteria = new UserSearchCriteria(
            searchText: $query->searchText,
            createdFrom: self::parseDateTime($query->createdFrom),
            createdTo: self::parseDateTime($query->createdTo),
            allowedEmailDomain: $emailDomainScope?->domain,
        );
        $page = new Page($query->page, $query->limit);
        $sort = Sort::fromScalars(UserSortField::class, $query->sorting, $query->orderBy);

        // 2. Execute paginated domain search
        $result = $this->userListProvider->search($criteria, $page, $sort);

        // 3. Batch-preload out-of-aggregate data before mapping
        $ids = array_map(
            static fn (User $user): string => $user->id()->toString(),
            $result->items,
        );
        $this->metadataDataLoader->preload($ids);

        // 4. Map entities and preloaded metadata into the paginated response DTO
        return PaginatedResponse::from(
            $result,
            fn (User $user): UserListItemResponse => UserListItemResponse::fromEntity(
                $user,
                $this->metadataDataLoader->resolve($user->id()->toString()),
            ),
        );
    }

    private static function parseDateTime(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === trim($value)) {
            return null;
        }

        $trimmed = trim($value);
        $parsed = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $trimmed);
        if (false !== $parsed) {
            return $parsed;
        }

        $dateOnly = \DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, new \DateTimeZone('UTC'));
        if (false !== $dateOnly) {
            return $dateOnly;
        }

        throw new \InvalidArgumentException(sprintf('Invalid ISO 8601 date/time "%s".', $value));
    }
}
