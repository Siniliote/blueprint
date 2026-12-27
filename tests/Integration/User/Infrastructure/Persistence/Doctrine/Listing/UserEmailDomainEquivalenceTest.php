<?php

declare(strict_types=1);

namespace App\Tests\Integration\User\Infrastructure\Persistence\Doctrine\Listing;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use App\User\Domain\Entity\User;
use App\User\Domain\Listing\UserListProviderInterface;
use App\User\Domain\Listing\UserSearchCriteria;
use App\User\Domain\Security\EmailDomainScope;
use App\User\Domain\Security\UserEmailDomainPermissionStrategy;
use App\User\Domain\Security\UserPermissionNode;
use App\User\Domain\Security\UserResourceContext;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * ADR-0007 §2.5: verifies strict parity between the in-memory scope strategy
 * (UserEmailDomainPermissionStrategy) and the SQL listing filter (DoctrineUserListProvider / UserQueryBuilder).
 */
final class UserEmailDomainEquivalenceTest extends KernelTestCase
{
    /**
     * @param list<string> $expectedEmails
     */
    #[DataProvider('provideEquivalenceScenarios')]
    public function testInMemoryStrategyMatchesSqlListingFilter(
        ?string $rawScopeDomain,
        array $expectedEmails,
    ): void {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $listProvider = $container->get(UserListProviderInterface::class);
        $decisionMaker = $container->get(PermissionDecisionMaker::class);
        $strategy = $container->get(UserEmailDomainPermissionStrategy::class);

        $seededUsers = [
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d01', 'alice@acme.test', 'Alice', 'Acme'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d02', 'BOB@ACME.TEST', 'Bob', 'Acme'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d03', 'sub@sub.acme.test', 'Sub', 'Acme'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d04', 'prefix@myacme.test', 'Prefix', 'Acme'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d05', 'suffix@acme.test.evil.com', 'Suffix', 'Evil'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d06', 'eve@other.test', 'Eve', 'Other'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d07', 'fran@sub.other.test', 'Fran', 'Other'),
        ];

        foreach ($seededUsers as $user) {
            $em->persist($user);
        }
        $em->flush();
        $em->clear();

        $permission = new Permission(UserPermissionNode::User, Action::Read);
        $scopes = null !== $rawScopeDomain
            ? new SecurityScopes(new EmailDomainScope($rawScopeDomain))
            : SecurityScopes::empty();

        $subject = new AuthenticatedSubject(
            identifier: 'auditor@example.com',
            permissions: new PermissionSet($permission),
            scopes: $scopes,
        );

        // 1. Evaluate SQL listing filter
        $sqlResult = $listProvider->search(
            criteria: new UserSearchCriteria(
                allowedEmailDomain: $subject->scopes->get(EmailDomainScope::class)?->domain,
            ),
            page: new Page(1, 50),
        );
        $sqlEmails = array_map(
            static fn (User $user): string => $user->email()->toString(),
            $sqlResult->items,
        );
        sort($sqlEmails);

        // 2. Evaluate in-memory strategy directly and via PermissionDecisionMaker::decideOn()
        $strategyEmails = [];
        $decisionMakerEmails = [];
        foreach ($seededUsers as $user) {
            $resource = UserResourceContext::fromUser($user);
            if ($strategy->evaluate($subject, $permission, $resource)->granted) {
                $strategyEmails[] = $user->email()->toString();
            }
            if ($decisionMaker->decideOn($subject, $permission, $resource)->granted) {
                $decisionMakerEmails[] = $user->email()->toString();
            }
        }
        sort($strategyEmails);
        sort($decisionMakerEmails);
        sort($expectedEmails);

        self::assertSame($expectedEmails, $sqlEmails);
        self::assertSame($strategyEmails, $sqlEmails);
        self::assertSame($decisionMakerEmails, $sqlEmails);
    }

    /**
     * @return iterable<string, array{?string, list<string>}>
     */
    public static function provideEquivalenceScenarios(): iterable
    {
        yield 'without EmailDomainScope (unrestricted)' => [
            null,
            [
                'alice@acme.test',
                'bob@acme.test',
                'eve@other.test',
                'fran@sub.other.test',
                'prefix@myacme.test',
                'sub@sub.acme.test',
                'suffix@acme.test.evil.com',
            ],
        ];

        yield 'matching root domain excludes subdomains and similar names' => [
            'acme.test',
            [
                'alice@acme.test',
                'bob@acme.test',
            ],
        ];

        yield 'mixed case and leading @ in scope' => [
            '  @ACME.TEST  ',
            [
                'alice@acme.test',
                'bob@acme.test',
            ],
        ];

        yield 'subdomain scope matches only exact subdomain' => [
            'sub.acme.test',
            [
                'sub@sub.acme.test',
            ],
        ];

        yield 'other domain excludes its subdomain' => [
            'other.test',
            [
                'eve@other.test',
            ],
        ];

        yield 'unknown domain returns empty set' => [
            'nonexistent.test',
            [],
        ];
    }

    private function makeUser(string $id, string $email, string $firstName, string $lastName): User
    {
        return User::register(
            UserId::fromString($id),
            Email::fromString($email),
            $firstName,
            $lastName,
            new \DateTimeImmutable('2026-01-15T10:00:00+00:00'),
        );
    }
}
