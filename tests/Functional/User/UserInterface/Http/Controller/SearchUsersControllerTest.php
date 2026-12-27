<?php

declare(strict_types=1);

namespace App\Tests\Functional\User\UserInterface\Http\Controller;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\User\Domain\Entity\User;
use App\User\Domain\Security\EmailDomainScope;
use App\User\Domain\Security\UserPermissionNode;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class SearchUsersControllerTest extends WebTestCase
{
    public function testUnauthenticatedAccessReturns401ProblemDetails(): void
    {
        $client = self::createClient();
        $client->jsonRequest('POST', '/api/users/search', []);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        /** @var array{status: int, code: string, instance: string} $problem */
        $problem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(401, $problem['status']);
        self::assertSame('unauthorized', $problem['code']);
        self::assertStringStartsWith('urn:uuid:', $problem['instance']);
    }

    public function testEmptyJsonBodyReturnsStrictItemsAndTotalContract(): void
    {
        $client = self::createClient();
        $this->seedUsers([
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01', 'alice@acme.test', 'Alice', 'Martin', '2026-01-10T10:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02', 'bob@other.test', 'Bob', 'Dupont', '2026-01-15T10:00:00+00:00'),
        ]);

        $client->loginUser($this->makeAuthorizedUser('admin@example.com'));
        $client->request(
            'POST',
            '/api/users/search',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{}',
        );

        self::assertResponseIsSuccessful();

        /** @var array{items: list<array{id: string, email: string, emailDomain: string, firstName: string, lastName: string, createdAt: string, updatedAt: string}>, total: int} $body */
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(['items', 'total'], array_keys($body));
        self::assertSame(2, $body['total']);
        self::assertCount(2, $body['items']);
        self::assertSame('acme.test', $body['items'][0]['emailDomain']);
        self::assertSame('other.test', $body['items'][1]['emailDomain']);
    }

    public function testFiltersSearchTextWithLikeEscapingAndDateRange(): void
    {
        $client = self::createClient();
        $this->seedUsers([
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11', 'alice@acme.test', 'Alice', '50%_Special', '2026-01-05T08:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12', 'bob@acme.test', 'Bob', '5000XSpecial', '2026-02-10T12:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b13', 'charlie@acme.test', 'Charlie', 'Regular', '2026-03-20T18:00:00+00:00'),
        ]);

        $admin = $this->makeAuthorizedUser('admin@example.com');

        // searchText with literal % and _ must NOT act as SQL wildcards
        $escapedResult = $this->postSearch($client, $admin, [
            'query' => ['searchText' => '50%_'],
        ]);
        self::assertSame(1, $escapedResult['total']);
        self::assertSame(['alice@acme.test'], array_column($escapedResult['items'], 'email'));

        // createdFrom filter
        $fromResult = $this->postSearch($client, $admin, [
            'query' => ['createdFrom' => '2026-02-01T00:00:00+00:00'],
        ]);
        self::assertSame(2, $fromResult['total']);
        self::assertSame(['bob@acme.test', 'charlie@acme.test'], array_column($fromResult['items'], 'email'));

        // createdTo filter
        $toResult = $this->postSearch($client, $admin, [
            'query' => ['createdTo' => '2026-02-15T00:00:00+00:00'],
        ]);
        self::assertSame(2, $toResult['total']);
        self::assertSame(['alice@acme.test', 'bob@acme.test'], array_column($toResult['items'], 'email'));

        // Combined createdFrom + createdTo filter
        $rangeResult = $this->postSearch($client, $admin, [
            'query' => [
                'createdFrom' => '2026-02-01T00:00:00+00:00',
                'createdTo' => '2026-02-28T23:59:59+00:00',
            ],
        ]);
        self::assertSame(1, $rangeResult['total']);
        self::assertSame(['bob@acme.test'], array_column($rangeResult['items'], 'email'));
    }

    public function testSortingAscDescAndDeterministicIdTieBreaker(): void
    {
        $client = self::createClient();
        $idLow = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b21';
        $idHigh = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b22';
        $idThird = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b23';

        // Two users share the exact same lastName ("Martin") to verify tie-breaker (id ASC)
        $this->seedUsers([
            $this->makeUser($idHigh, 'zoe@acme.test', 'Zoe', 'Martin', '2026-01-10T10:00:00+00:00'),
            $this->makeUser($idLow, 'aaron@acme.test', 'Aaron', 'Martin', '2026-01-10T10:00:00+00:00'),
            $this->makeUser($idThird, 'claire@acme.test', 'Claire', 'Alpha', '2026-01-20T10:00:00+00:00'),
        ]);

        $admin = $this->makeAuthorizedUser('admin@example.com');

        // Sort by lastName ASC -> Alpha, then Martin (idLow before idHigh via id ASC tie-breaker)
        $asc = $this->postSearch($client, $admin, [
            'sorting' => 'lastName',
            'orderBy' => 'asc',
        ]);
        self::assertSame([$idThird, $idLow, $idHigh], array_column($asc['items'], 'id'));

        // Sort by lastName DESC -> Martin (idLow still before idHigh via id ASC tie-breaker), then Alpha
        $desc = $this->postSearch($client, $admin, [
            'sorting' => 'lastName',
            'orderBy' => 'desc',
        ]);
        self::assertSame([$idLow, $idHigh, $idThird], array_column($desc['items'], 'id'));

        // Sort by email DESC
        $emailDesc = $this->postSearch($client, $admin, [
            'sorting' => 'email',
            'orderBy' => 'desc',
        ]);
        self::assertSame(['zoe@acme.test', 'claire@acme.test', 'aaron@acme.test'], array_column($emailDesc['items'], 'email'));
    }

    public function testPaginationPage2WithLimit1PreservesTotalAndDoesNotOverlap(): void
    {
        $client = self::createClient();
        $this->seedUsers([
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b31', 'a@acme.test', 'A', 'User', '2026-01-01T10:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b32', 'b@acme.test', 'B', 'User', '2026-01-02T10:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b33', 'c@acme.test', 'C', 'User', '2026-01-03T10:00:00+00:00'),
        ]);

        $admin = $this->makeAuthorizedUser('admin@example.com');

        $page1 = $this->postSearch($client, $admin, [
            'page' => 1,
            'limit' => 1,
            'sorting' => 'email',
            'orderBy' => 'asc',
        ]);
        $page2 = $this->postSearch($client, $admin, [
            'page' => 2,
            'limit' => 1,
            'sorting' => 'email',
            'orderBy' => 'asc',
        ]);

        self::assertSame(3, $page1['total']);
        self::assertCount(1, $page1['items']);
        self::assertSame('a@acme.test', $page1['items'][0]['email']);

        self::assertSame(3, $page2['total']);
        self::assertCount(1, $page2['items']);
        self::assertSame('b@acme.test', $page2['items'][0]['email']);
        self::assertNotSame($page1['items'][0]['id'], $page2['items'][0]['id']);
    }

    public function testUnknownSortingFieldReturns422ValidationError(): void
    {
        $client = self::createClient();
        $client->loginUser($this->makeAuthorizedUser('admin@example.com'));

        $client->jsonRequest('POST', '/api/users/search', [
            'sorting' => 'nonExistentField',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        /** @var array{status: int, code: string, errors: list<array{pointer: string, detail: string}>} $problem */
        $problem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(422, $problem['status']);
        self::assertSame('validation_failed', $problem['code']);
        self::assertSame('/sorting', $problem['errors'][0]['pointer']);
    }

    public function testSecurityPerimeterIsolatesItemsAndTotalEvenWhenClientFiltersOutside(): void
    {
        $client = self::createClient();
        $this->seedUsers([
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b41', 'alice@acme.test', 'Alice', 'Acme', '2026-01-01T10:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b42', 'bob@acme.test', 'Bob', 'Acme', '2026-01-02T10:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b43', 'eve@other.test', 'Eve', 'Other', '2026-01-03T10:00:00+00:00'),
        ]);

        // Restricted subject scoped to acme.test via server-side SecurityUser
        $acmeTenant = $this->makeAuthorizedUser('tenant@acme.test', 'acme.test');

        $allInPerimeter = $this->postSearch($client, $acmeTenant, [
            'sorting' => 'email',
            'orderBy' => 'asc',
        ]);
        self::assertSame(2, $allInPerimeter['total']);
        self::assertSame(['alice@acme.test', 'bob@acme.test'], array_column($allInPerimeter['items'], 'email'));

        // Even if the client explicitly searches for a user in another domain, perimeter blocks it
        $outsideSearch = $this->postSearch($client, $acmeTenant, [
            'query' => ['searchText' => 'eve@other.test'],
        ]);
        self::assertSame(0, $outsideSearch['total']);
        self::assertSame([], $outsideSearch['items']);
    }

    public function testStatelessHeaderAuthenticationEnforcesPerimeter(): void
    {
        $client = self::createClient();
        $this->seedUsers([
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b51', 'alice@acme.test', 'Alice', 'Acme', '2026-01-01T10:00:00+00:00'),
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b52', 'eve@other.test', 'Eve', 'Other', '2026-01-03T10:00:00+00:00'),
        ]);

        $client->request(
            'POST',
            '/api/users/search',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_AUTH_SUBJECT' => 'tenant@other.test',
                'HTTP_X_AUTH_PERMISSIONS' => 'user:read',
                'HTTP_X_AUTH_EMAIL_DOMAIN' => 'other.test',
            ],
            content: '{}',
        );
        self::assertResponseIsSuccessful();

        /** @var array{items: list<array{email: string}>, total: int} $otherTenant */
        $otherTenant = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(1, $otherTenant['total']);
        self::assertSame(['eve@other.test'], array_column($otherTenant['items'], 'email'));
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('provideAuthorizationMatrixCases')]
    public function testAuthorizationMatrixReturnsExpectedStatusAndProblemDetails(
        array $headers,
        int $expectedStatus,
        ?string $expectedProblemCode,
    ): void {
        $client = self::createClient();
        $this->seedUsers([
            $this->makeUser('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b61', 'alice@acme.test', 'Alice', 'Acme', '2026-01-01T10:00:00+00:00'),
        ]);

        $client->request(
            'POST',
            '/api/users/search',
            server: array_merge(['CONTENT_TYPE' => 'application/json'], $headers),
            content: '{}',
        );

        self::assertResponseStatusCodeSame($expectedStatus);

        if (null !== $expectedProblemCode) {
            self::assertResponseHeaderSame('content-type', 'application/problem+json');

            /** @var array{status: int, code: string, instance: string} $problem */
            $problem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame($expectedStatus, $problem['status']);
            self::assertSame($expectedProblemCode, $problem['code']);
            self::assertStringStartsWith('urn:uuid:', $problem['instance']);

            return;
        }

        /** @var array{items: list<array{email: string}>, total: int} $body */
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(1, $body['total']);
        self::assertSame(['alice@acme.test'], array_column($body['items'], 'email'));
    }

    /**
     * @return iterable<string, array{array<string, string>, int, ?string}>
     */
    public static function provideAuthorizationMatrixCases(): iterable
    {
        yield '401 when X-Auth-Subject header is absent' => [
            [],
            Response::HTTP_UNAUTHORIZED,
            'unauthorized',
        ];

        yield '401 when X-Auth-Subject header is blank' => [
            ['HTTP_X_AUTH_SUBJECT' => '   '],
            Response::HTTP_UNAUTHORIZED,
            'unauthorized',
        ];

        yield '403 when authenticated without permissions header' => [
            ['HTTP_X_AUTH_SUBJECT' => 'user@acme.test'],
            Response::HTTP_FORBIDDEN,
            'forbidden',
        ];

        yield '403 when authenticated with wrong action permission' => [
            [
                'HTTP_X_AUTH_SUBJECT' => 'user@acme.test',
                'HTTP_X_AUTH_PERMISSIONS' => 'user:create,user:delete',
            ],
            Response::HTTP_FORBIDDEN,
            'forbidden',
        ];

        yield '403 when authenticated with unknown permission code' => [
            [
                'HTTP_X_AUTH_SUBJECT' => 'user@acme.test',
                'HTTP_X_AUTH_PERMISSIONS' => 'unknown:read',
            ],
            Response::HTTP_FORBIDDEN,
            'forbidden',
        ];

        yield '200 when authenticated with user:read permission' => [
            [
                'HTTP_X_AUTH_SUBJECT' => 'user@acme.test',
                'HTTP_X_AUTH_PERMISSIONS' => 'user:read',
            ],
            Response::HTTP_OK,
            null,
        ];

        yield '200 when authenticated with user:read among multiple permissions and matching scope' => [
            [
                'HTTP_X_AUTH_SUBJECT' => 'user@acme.test',
                'HTTP_X_AUTH_PERMISSIONS' => 'user:create, user:read',
                'HTTP_X_AUTH_EMAIL_DOMAIN' => 'acme.test',
            ],
            Response::HTTP_OK,
            null,
        ];
    }

    /**
     * @param non-empty-string $identifier
     */
    private function makeAuthorizedUser(string $identifier, ?string $allowedEmailDomain = null): SecurityUser
    {
        return new SecurityUser(
            identifier: $identifier,
            permissions: new PermissionSet(new Permission(UserPermissionNode::User, Action::Read)),
            scopes: null !== $allowedEmailDomain
                ? new SecurityScopes(new EmailDomainScope($allowedEmailDomain))
                : SecurityScopes::empty(),
        );
    }

    /**
     * @param list<User> $users
     */
    private function seedUsers(array $users): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($users as $user) {
            $em->persist($user);
        }
        $em->flush();
        $em->clear();
    }

    private function makeUser(
        string $id,
        string $email,
        string $firstName,
        string $lastName,
        string $createdAt,
    ): User {
        return User::register(
            UserId::fromString($id),
            Email::fromString($email),
            $firstName,
            $lastName,
            new \DateTimeImmutable($createdAt),
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{items: list<array{id: string, email: string, emailDomain: string, firstName: string, lastName: string, createdAt: string, updatedAt: string}>, total: int}
     */
    private function postSearch(KernelBrowser $client, SecurityUser $user, array $payload): array
    {
        $subject = $user->toAuthenticatedSubject();
        $server = ['HTTP_X_AUTH_SUBJECT' => $subject->identifier];

        $permissionCodes = array_map(
            static fn (Permission $permission): string => $permission->key(),
            $subject->permissions->all(),
        );
        if ([] !== $permissionCodes) {
            $server['HTTP_X_AUTH_PERMISSIONS'] = implode(',', $permissionCodes);
        }

        $emailDomainScope = $subject->scopes->get(EmailDomainScope::class);
        if (null !== $emailDomainScope) {
            $server['HTTP_X_AUTH_EMAIL_DOMAIN'] = $emailDomainScope->domain;
        }

        $client->jsonRequest('POST', '/api/users/search', $payload, $server);
        self::assertResponseIsSuccessful();

        /** @var array{items: list<array{id: string, email: string, emailDomain: string, firstName: string, lastName: string, createdAt: string, updatedAt: string}>, total: int} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
