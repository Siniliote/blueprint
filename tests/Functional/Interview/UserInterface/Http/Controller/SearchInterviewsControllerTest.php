<?php

declare(strict_types=1);

namespace App\Tests\Functional\Interview\UserInterface\Http\Controller;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class SearchInterviewsControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'interview:read',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    public function testEmptyJsonBodyReturnsStrictContractAndDeterministicDefaultOrder(): void
    {
        $client = self::createClient();
        $idGenerator = self::getContainer()->get(InterviewIdGenerator::class);

        $t1 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $t2 = new \DateTimeImmutable('2026-03-02T10:00:00+00:00');

        $alice = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9a01'),
            CollaboratorName::fromString('Alice Back'),
            CollaboratorProfile::BACK,
            $t1,
        );
        // Two interviews with tied createdAt (t2) -> id ASC tie-breaker; older (t1) comes last in createdAt DESC
        $iOlder = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9a10'),
            $alice,
            InterviewPeriod::fromString('S2 2025'),
            $t1,
            [],
            $idGenerator,
            $t1,
        );
        $iNewHigh = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9a12'),
            $alice,
            InterviewPeriod::fromString('S2 2026'),
            $t2,
            [],
            $idGenerator,
            $t2,
        );
        $iNewLow = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9a11'),
            $alice,
            InterviewPeriod::fromString('S1 2026'),
            $t2,
            [],
            $idGenerator,
            $t2,
        );
        $this->seed([$alice, $iOlder, $iNewHigh, $iNewLow]);

        $client->request(
            'POST',
            '/api/interviews/search',
            server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
            content: '{}',
        );
        self::assertResponseIsSuccessful();

        /** @var array{items: list<array{id: string, collaboratorId: string, collaboratorName: string, collaboratorProfile: string, period: string, status: string, accessStatus: string}>, total: int} $body */
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(['items', 'total'], array_keys($body));
        self::assertSame(3, $body['total']);
        self::assertSame(
            [$iNewLow->id()->toString(), $iNewHigh->id()->toString(), $iOlder->id()->toString()],
            array_column($body['items'], 'id'),
        );
        self::assertSame('Alice Back', $body['items'][0]['collaboratorName']);
        self::assertSame('INACTIVE', $body['items'][0]['accessStatus']);
    }

    public function testFiltersCollaboratorProfilePeriodEscapingStatusAndAccessStatus(): void
    {
        $client = self::createClient();
        $idGenerator = self::getContainer()->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $alice = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9b01'),
            CollaboratorName::fromString('Alice Back'),
            CollaboratorProfile::BACK,
            $now,
        );
        $bob = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9b02'),
            CollaboratorName::fromString('Bob Front'),
            CollaboratorProfile::FRONT,
            $now,
        );

        $iSpecial = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9b11'),
            $alice,
            InterviewPeriod::fromString('Q1 50%_Rev\\2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $iWildcardTrap = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9b12'),
            $alice,
            InterviewPeriod::fromString('Q1 5000XRev2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $iFrontClosed = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9b13'),
            $bob,
            InterviewPeriod::fromString('Annual 2025'),
            $now,
            [],
            $idGenerator,
            $now,
        );

        $this->seed([$alice, $bob, $iSpecial, $iWildcardTrap, $iFrontClosed]);

        // Set iFrontClosed status to CLOSED in DB to verify status filter
        self::getContainer()->get(Connection::class)->executeStatement(
            "UPDATE interviews SET status = 'CLOSED' WHERE id = :id",
            ['id' => $iFrontClosed->id()->toString()],
        );

        // 1. Period filter case-insensitive + literal %, _, \ escaping (must NOT match wildcard trap)
        $escaped = $this->postSearch($client, ['query' => ['period' => '50%_rev\\']]);
        self::assertSame(1, $escaped['total']);
        self::assertSame([$iSpecial->id()->toString()], array_column($escaped['items'], 'id'));

        // 2. Filter by collaboratorId
        $byCollab = $this->postSearch($client, ['query' => ['collaboratorId' => $bob->id()->toString()]]);
        self::assertSame([$iFrontClosed->id()->toString()], array_column($byCollab['items'], 'id'));

        // 3. Filter by profile
        $frontOnly = $this->postSearch($client, ['query' => ['profile' => 'FRONT']]);
        self::assertSame([$iFrontClosed->id()->toString()], array_column($frontOnly['items'], 'id'));

        $backOnly = $this->postSearch($client, ['query' => ['profile' => 'BACK']]);
        self::assertSame(2, $backOnly['total']);

        // 4. Filter by status
        $closedOnly = $this->postSearch($client, ['query' => ['status' => 'CLOSED']]);
        self::assertSame([$iFrontClosed->id()->toString()], array_column($closedOnly['items'], 'id'));

        $prepOnly = $this->postSearch($client, ['query' => ['status' => 'PREPARATION']]);
        self::assertSame(2, $prepOnly['total']);

        // 5. Filter by accessStatus: INACTIVE returns all in Tranche 1; ACTIVE/REVOKED/EXPIRED return 0
        $inactiveAccess = $this->postSearch($client, ['query' => ['accessStatus' => 'INACTIVE']]);
        self::assertSame(3, $inactiveAccess['total']);

        foreach (['ACTIVE', 'REVOKED', 'EXPIRED'] as $otherAccessStatus) {
            $empty = $this->postSearch($client, ['query' => ['accessStatus' => $otherAccessStatus]]);
            self::assertSame(0, $empty['total']);
            self::assertSame([], $empty['items']);
        }
    }

    public function testSortingOnEverySortFieldAndPaginationPreserveTotalWithoutOverlap(): void
    {
        $client = self::createClient();
        $idGenerator = self::getContainer()->get(InterviewIdGenerator::class);
        $connection = self::getContainer()->get(Connection::class);

        $t1 = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $t2 = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');
        $t3 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $alice = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9c01'),
            CollaboratorName::fromString('Alice Back'),
            CollaboratorProfile::BACK,
            $t1,
        );

        $iA = Interview::open(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9c11'), $alice, InterviewPeriod::fromString('Alpha 2026'), $t1, [], $idGenerator, $t1);
        $iB = Interview::open(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9c12'), $alice, InterviewPeriod::fromString('Beta 2026'), $t2, [], $idGenerator, $t2);
        $iC = Interview::open(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c9c13'), $alice, InterviewPeriod::fromString('Charlie 2026'), $t3, [], $idGenerator, $t3);

        $this->seed([$alice, $iA, $iB, $iC]);

        // Set distinct updated_at, status, and last_collaborator_accessed_at so every InterviewSortField produces a distinct deterministic order
        $connection->executeStatement(
            "UPDATE interviews SET updated_at = '2026-04-03 10:00:00+00', status = 'PREPARATION', last_collaborator_accessed_at = '2026-05-02 10:00:00+00' WHERE id = :id",
            ['id' => $iA->id()->toString()],
        );
        $connection->executeStatement(
            "UPDATE interviews SET updated_at = '2026-04-01 10:00:00+00', status = 'CLOSED', last_collaborator_accessed_at = '2026-05-03 10:00:00+00' WHERE id = :id",
            ['id' => $iB->id()->toString()],
        );
        $connection->executeStatement(
            "UPDATE interviews SET updated_at = '2026-04-02 10:00:00+00', status = 'IN_PROGRESS', last_collaborator_accessed_at = '2026-05-01 10:00:00+00' WHERE id = :id",
            ['id' => $iC->id()->toString()],
        );

        // createdAt ASC
        $byCreatedAt = $this->postSearch($client, ['sorting' => 'createdAt', 'orderBy' => 'asc']);
        self::assertSame(['Alpha 2026', 'Beta 2026', 'Charlie 2026'], array_column($byCreatedAt['items'], 'period'));

        // updatedAt ASC: iB (04-01), iC (04-02), iA (04-03)
        $byUpdatedAt = $this->postSearch($client, ['sorting' => 'updatedAt', 'orderBy' => 'asc']);
        self::assertSame(['Beta 2026', 'Charlie 2026', 'Alpha 2026'], array_column($byUpdatedAt['items'], 'period'));

        // period DESC + pagination (page 1 & page 2 with limit 1)
        $page1 = $this->postSearch($client, ['sorting' => 'period', 'orderBy' => 'desc', 'page' => 1, 'limit' => 1]);
        $page2 = $this->postSearch($client, ['sorting' => 'period', 'orderBy' => 'desc', 'page' => 2, 'limit' => 1]);
        self::assertSame(3, $page1['total']);
        self::assertSame(['Charlie 2026'], array_column($page1['items'], 'period'));
        self::assertSame(3, $page2['total']);
        self::assertSame(['Beta 2026'], array_column($page2['items'], 'period'));

        // status ASC: CLOSED (iB), IN_PROGRESS (iC), PREPARATION (iA)
        $byStatus = $this->postSearch($client, ['sorting' => 'status', 'orderBy' => 'asc']);
        self::assertSame(['CLOSED', 'IN_PROGRESS', 'PREPARATION'], array_column($byStatus['items'], 'status'));

        // lastAccessedAt ASC: iC (05-01), iA (05-02), iB (05-03)
        $byLastAccessed = $this->postSearch($client, ['sorting' => 'lastAccessedAt', 'orderBy' => 'asc']);
        self::assertSame(['Charlie 2026', 'Alpha 2026', 'Beta 2026'], array_column($byLastAccessed['items'], 'period'));
        self::assertSame('2026-05-01T10:00:00+00:00', $byLastAccessed['items'][0]['lastCollaboratorAccessedAt']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideMalformedSearchPayloads')]
    public function testMalformedSearchInputsReturn422ProblemDetails(
        array $payload,
        string $expectedPointer,
    ): void {
        $client = self::createClient();

        $client->jsonRequest('POST', '/api/interviews/search', $payload, self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        /** @var array{status: int, code: string, errors: list<array{pointer: string}>} $problem */
        $problem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(422, $problem['status']);
        self::assertSame('validation_failed', $problem['code']);
        self::assertContains($expectedPointer, array_column($problem['errors'], 'pointer'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideMalformedSearchPayloads(): iterable
    {
        yield 'empty collaboratorId' => [['query' => ['collaboratorId' => '']], '/query/collaboratorId'];
        yield 'whitespace collaboratorId' => [['query' => ['collaboratorId' => '   ']], '/query/collaboratorId'];
        yield 'invalid UUID collaboratorId' => [['query' => ['collaboratorId' => 'not-a-uuid']], '/query/collaboratorId'];
        yield 'invalid profile' => [['query' => ['profile' => 'FULLSTACK']], '/query/profile'];
        yield 'period too long' => [['query' => ['period' => str_repeat('a', 65)]], '/query/period'];
        yield 'invalid status' => [['query' => ['status' => 'INVALID']], '/query/status'];
        yield 'invalid accessStatus' => [['query' => ['accessStatus' => 'INVALID']], '/query/accessStatus'];
        yield 'unknown sorting field' => [['sorting' => 'unknown'], '/sorting'];
        yield 'invalid orderBy direction' => [['orderBy' => 'sideways'], '/orderBy'];
        yield 'limit zero' => [['limit' => 0], '/limit'];
        yield 'limit above max' => [['limit' => 101], '/limit'];
        yield 'page zero' => [['page' => 0], '/page'];
    }

    /**
     * @param list<object> $entities
     */
    private function seed(array $entities): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($entities as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $em->clear();
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{items: list<array{id: string, collaboratorId: string, collaboratorName: string, collaboratorProfile: string, period: string, status: string, accessStatus: string, lastCollaboratorAccessedAt: ?string}>, total: int}
     */
    private function postSearch(KernelBrowser $client, array $payload): array
    {
        $client->jsonRequest('POST', '/api/interviews/search', $payload, self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        /** @var array{items: list<array{id: string, collaboratorId: string, collaboratorName: string, collaboratorProfile: string, period: string, status: string, accessStatus: string, lastCollaboratorAccessedAt: ?string}>, total: int} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
