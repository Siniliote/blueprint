<?php

declare(strict_types=1);

namespace App\Tests\Functional\Interview\UserInterface\Http\Controller;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * @phpstan-import-type Params from DriverManager
 */
final class InterviewAuthorizationMatrixTest extends WebTestCase
{
    private const string COLLABORATOR_ID = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c9f01';
    private const string INTERVIEW_ID = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c9f11';
    private const string INTERVIEW_WITH_ACCESS_ID = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c9f12';

    private const string ALL_INTERVIEW_PERMISSIONS = 'collaborator:create,collaborator:read,interview:create,interview:read,interview_access:create,interview_access:update,interview_access:read';

    protected function tearDown(): void
    {
        /** @var Connection $defaultConnection */
        $defaultConnection = self::getContainer()->get(Connection::class);
        /** @var Params $params */
        $params = $defaultConnection->getParams();
        $cleanupConnection = DriverManager::getConnection($params);

        try {
            $cleanupConnection->executeStatement(
                'DELETE FROM interview_access_events WHERE interview_id IN (:id1, :id2)',
                ['id1' => self::INTERVIEW_ID, 'id2' => self::INTERVIEW_WITH_ACCESS_ID],
            );
        } finally {
            $cleanupConnection->close();
        }

        parent::tearDown();
    }

    /**
     * @param ?array<string, mixed> $payload
     */
    #[DataProvider('provideAllEndpoints')]
    public function testAuthorizationMatrixOnEveryEndpoint(
        string $method,
        string $uri,
        ?array $payload,
        string $requiredPermissions,
        ?string $writeOnlyPermission,
        int $expectedSuccessStatus,
    ): void {
        $client = self::createClient();
        $this->seedBaselineData();

        // 1. Anonymous (no X-Auth-Subject) -> 401
        $this->sendRequest($client, $method, $uri, $payload, []);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');

        // 2. Malformed X-Auth-Role values -> 401
        foreach (['', '   ', 'ADMIN', 'lead'] as $malformedRole) {
            $this->sendRequest($client, $method, $uri, $payload, [
                'HTTP_X_AUTH_SUBJECT' => 'actor@example.com',
                'HTTP_X_AUTH_PERMISSIONS' => self::ALL_INTERVIEW_PERMISSIONS,
                'HTTP_X_AUTH_ROLE' => $malformedRole,
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
            $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');
        }

        // 3. Missing X-Auth-Role (with all RBAC permissions) -> 403
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'actor@example.com',
            'HTTP_X_AUTH_PERMISSIONS' => self::ALL_INTERVIEW_PERMISSIONS,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

        // 4. COLLABORATOR (with all RBAC permissions) -> 403
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'collab@example.com',
            'HTTP_X_AUTH_PERMISSIONS' => self::ALL_INTERVIEW_PERMISSIONS,
            'HTTP_X_AUTH_ROLE' => 'COLLABORATOR',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

        // 5. CTO (with all RBAC permissions) -> 403
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'cto@example.com',
            'HTTP_X_AUTH_PERMISSIONS' => self::ALL_INTERVIEW_PERMISSIONS,
            'HTTP_X_AUTH_ROLE' => 'CTO',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

        // 6. LEAD without RBAC permissions -> 403
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
            'HTTP_X_AUTH_ROLE' => 'LEAD',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

        // 7. LEAD with write permission ONLY (missing :read) on write endpoints -> 403 before DB persistence
        if (null !== $writeOnlyPermission) {
            $collaboratorsBefore = $this->countRows('collaborators');
            $interviewsBefore = $this->countRows('interviews');
            $entriesBefore = $this->countRows('interview_question_entries');
            $accessesBefore = $this->countRows('interview_accesses');
            $accessEventsBefore = $this->countAccessEvents();

            $this->sendRequest($client, $method, $uri, $payload, [
                'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
                'HTTP_X_AUTH_PERMISSIONS' => $writeOnlyPermission,
                'HTTP_X_AUTH_ROLE' => 'LEAD',
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
            $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

            self::assertSame($collaboratorsBefore, $this->countRows('collaborators'));
            self::assertSame($interviewsBefore, $this->countRows('interviews'));
            self::assertSame($entriesBefore, $this->countRows('interview_question_entries'));
            self::assertSame($accessesBefore, $this->countRows('interview_accesses'));
            self::assertSame($accessEventsBefore, $this->countAccessEvents());
        }

        // 8. LEAD with exact required permissions -> 200 or 201
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
            'HTTP_X_AUTH_PERMISSIONS' => $requiredPermissions,
            'HTTP_X_AUTH_ROLE' => 'LEAD',
        ]);
        self::assertResponseStatusCodeSame($expectedSuccessStatus);
    }

    /**
     * @return iterable<string, array{string, string, ?array<string, mixed>, string, ?string, int}>
     */
    public static function provideAllEndpoints(): iterable
    {
        yield 'GET /api/collaborators' => [
            'GET',
            '/api/collaborators',
            null,
            'collaborator:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'GET /api/collaborators/{id}' => [
            'GET',
            '/api/collaborators/'.self::COLLABORATOR_ID,
            null,
            'collaborator:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'POST /api/collaborators' => [
            'POST',
            '/api/collaborators',
            ['displayName' => 'New Collaborator', 'profile' => 'FRONT'],
            'collaborator:create,collaborator:read',
            'collaborator:create',
            Response::HTTP_CREATED,
        ];

        yield 'GET /api/interviews/{id}' => [
            'GET',
            '/api/interviews/'.self::INTERVIEW_ID,
            null,
            'interview:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'POST /api/interviews' => [
            'POST',
            '/api/interviews',
            [
                'collaboratorId' => self::COLLABORATOR_ID,
                'period' => 'S2 2026',
            ],
            'interview:create,interview:read',
            'interview:create',
            Response::HTTP_CREATED,
        ];

        yield 'POST /api/interviews/search' => [
            'POST',
            '/api/interviews/search',
            [],
            'interview:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'POST /api/interviews/{id}/access' => [
            'POST',
            '/api/interviews/'.self::INTERVIEW_ID.'/access',
            [],
            'interview_access:create,interview:read',
            'interview_access:create',
            Response::HTTP_CREATED,
        ];

        yield 'POST /api/interviews/{id}/access/reset-password' => [
            'POST',
            '/api/interviews/'.self::INTERVIEW_WITH_ACCESS_ID.'/access/reset-password',
            [],
            'interview_access:update,interview:read',
            'interview_access:update',
            Response::HTTP_OK,
        ];

        yield 'POST /api/interviews/{id}/access/revoke' => [
            'POST',
            '/api/interviews/'.self::INTERVIEW_WITH_ACCESS_ID.'/access/revoke',
            null,
            'interview_access:update,interview:read',
            'interview_access:update',
            Response::HTTP_OK,
        ];

        yield 'POST /api/interviews/{id}/access/regenerate' => [
            'POST',
            '/api/interviews/'.self::INTERVIEW_WITH_ACCESS_ID.'/access/regenerate',
            [],
            'interview_access:update,interview:read',
            'interview_access:update',
            Response::HTTP_OK,
        ];

        yield 'GET /api/interviews/{id}/access/events' => [
            'GET',
            '/api/interviews/'.self::INTERVIEW_WITH_ACCESS_ID.'/access/events',
            null,
            'interview_access:read',
            null,
            Response::HTTP_OK,
        ];
    }

    private function seedBaselineData(): void
    {
        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::fromString(self::COLLABORATOR_ID),
            CollaboratorName::fromString('Baseline Collaborator'),
            CollaboratorProfile::BACK,
            $now,
        );
        $interview = Interview::open(
            InterviewId::fromString(self::INTERVIEW_ID),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $interviewWithAccess = Interview::open(
            InterviewId::fromString(self::INTERVIEW_WITH_ACCESS_ID),
            $collaborator,
            InterviewPeriod::fromString('S0 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $access = InterviewAccess::generate(
            InterviewAccessId::generate(),
            $interviewWithAccess,
            AccessTokenHash::fromString(hash('sha256', 'baseline-access-token')),
            'baseline-password-hash',
            null,
            $now,
        );

        $em->persist($collaborator);
        $em->persist($interview);
        $em->persist($interviewWithAccess);
        $em->persist($access);
        $em->flush();
        $em->clear();
    }

    /**
     * @param ?array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    private function sendRequest(
        KernelBrowser $client,
        string $method,
        string $uri,
        ?array $payload,
        array $headers,
    ): void {
        if (null !== $payload) {
            $client->request(
                $method,
                $uri,
                server: array_merge(['CONTENT_TYPE' => 'application/json'], $headers),
                content: json_encode($payload, \JSON_THROW_ON_ERROR),
            );

            return;
        }

        $client->request($method, $uri, server: $headers);
    }

    private function assertProblemCode(Response $response, int $expectedStatus, string $expectedCode): void
    {
        self::assertSame('application/problem+json', $response->headers->get('content-type'));

        /** @var array{status: int, code: string, instance: string} $problem */
        $problem = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($expectedStatus, $problem['status']);
        self::assertSame($expectedCode, $problem['code']);
        self::assertStringStartsWith('urn:uuid:', $problem['instance']);
    }

    private function countRows(string $table): int
    {
        $count = self::getContainer()->get(Connection::class)->fetchOne(sprintf('SELECT COUNT(*) FROM %s', $table));

        return is_numeric($count) ? (int) $count : 0;
    }

    private function countAccessEvents(): int
    {
        $count = self::getContainer()->get(Connection::class)->fetchOne(
            'SELECT COUNT(*) FROM interview_access_events WHERE interview_id IN (:id1, :id2)',
            ['id1' => self::INTERVIEW_ID, 'id2' => self::INTERVIEW_WITH_ACCESS_ID],
        );

        return is_numeric($count) ? (int) $count : 0;
    }
}
