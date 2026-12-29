<?php

declare(strict_types=1);

namespace App\Tests\Functional\Interview\UserInterface\Http\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * @phpstan-import-type Params from DriverManager
 */
final class InterviewAccessControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'collaborator:create,collaborator:read,interview:create,interview:read,interview_access:create,interview_access:update,interview_access:read,question_theme:create,question_theme:read,question:create,question:read',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    /** @var list<string> */
    private array $interviewIdsToClean = [];

    protected function tearDown(): void
    {
        if ([] !== $this->interviewIdsToClean) {
            /** @var Connection $defaultConnection */
            $defaultConnection = self::getContainer()->get(Connection::class);
            /** @var Params $params */
            $params = $defaultConnection->getParams();
            $cleanupConnection = DriverManager::getConnection($params);

            try {
                foreach (array_unique($this->interviewIdsToClean) as $interviewId) {
                    $cleanupConnection->executeStatement(
                        'DELETE FROM interview_access_events WHERE interview_id = :interviewId',
                        ['interviewId' => $interviewId],
                    );
                }
            } finally {
                $cleanupConnection->close();
                $this->interviewIdsToClean = [];
            }
        }

        parent::tearDown();
    }

    public function testFullAccessLifecycleGenerateResetRevokeRegenerateEventsAndZeroSecretStorage(): void
    {
        $client = self::createClient();

        // Seed a theme + question so the opened interview has frozen questions to verify preservation across regeneration
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => 'Architecture',
            'displayOrder' => 1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $theme */
        $theme = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $client->jsonRequest('POST', '/api/questions', [
            'themeId' => $theme['id'],
            'label' => 'Explain hexagonal architecture',
            'roleTarget' => 'ALL',
            'required' => true,
            'displayOrder' => 1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $interviewId = $this->createInterview($client, 'Alice Back', 'BACK', 'S1 2026');
        $client->request('GET', '/api/interviews/'.$interviewId, server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{questions: list<array<string, mixed>>} $initialInterview */
        $initialInterview = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(1, $initialInterview['questions']);

        // 1. POST /api/interviews/{id}/access with empty body -> 201 + auto-generated password + SVG QR
        $client->request(
            'POST',
            '/api/interviews/'.$interviewId.'/access',
            server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
            content: '{}',
        );
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        /** @var array{accessUrl: string, qrCodeSvg: string, qrCodeDataUri: string, generatedPassword: ?string, status: string, expiresAt: ?string} $generated */
        $generated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('ACTIVE', $generated['status']);
        self::assertNull($generated['expiresAt']);
        self::assertNotNull($generated['generatedPassword']);
        self::assertGreaterThanOrEqual(8, \strlen($generated['generatedPassword']));
        self::assertStringContainsString('/interview-access/', $generated['accessUrl']);
        self::assertStringContainsString('<svg', $generated['qrCodeSvg']);
        self::assertStringStartsWith('data:image/svg+xml;base64,', $generated['qrCodeDataUri']);
        $decodedSvg = base64_decode(substr($generated['qrCodeDataUri'], \strlen('data:image/svg+xml;base64,')), true);
        self::assertSame($generated['qrCodeSvg'], $decodedSvg);

        $plainToken1 = basename($generated['accessUrl']);
        $plainPassword1 = $generated['generatedPassword'];

        // Verify neither plain token nor plain password is stored in interview_accesses or interview_access_events
        $this->assertSecretsAbsentFromDatabase($interviewId, [$plainToken1, $plainPassword1]);

        // Second generate on same interview -> 409 interview_access_already_exists
        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access', [], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertProblemCode($client->getResponse(), 409, 'interview_access_already_exists');

        // 2. Reset password (auto-generated) -> 200 with generatedPassword !== null
        $client->request(
            'POST',
            '/api/interviews/'.$interviewId.'/access/reset-password',
            server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
            content: '{}',
        );
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        /** @var array{status: string, generatedPassword: ?string, expiresAt: ?string} $resetAuto */
        $resetAuto = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ACTIVE', $resetAuto['status']);
        self::assertNotNull($resetAuto['generatedPassword']);
        self::assertNotSame($plainPassword1, $resetAuto['generatedPassword']);
        $this->assertSecretsAbsentFromDatabase($interviewId, [$resetAuto['generatedPassword']]);

        // 3. Reset password (explicit) -> 200 with generatedPassword === null
        $explicitResetPassword = 'CustomResetPassword#2026';
        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access/reset-password', [
            'password' => $explicitResetPassword,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        /** @var array{status: string, generatedPassword: ?string} $resetExplicit */
        $resetExplicit = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ACTIVE', $resetExplicit['status']);
        self::assertNull($resetExplicit['generatedPassword']);
        $this->assertSecretsAbsentFromDatabase($interviewId, [$explicitResetPassword]);

        $passwordHashBeforeRegenerate = $this->fetchPasswordHash($interviewId);

        // 4. Regenerate from ACTIVE without password -> new URL/QR, password preserved, generatedPassword === null
        $client->request(
            'POST',
            '/api/interviews/'.$interviewId.'/access/regenerate',
            server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
            content: '{}',
        );
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        /** @var array{accessUrl: string, qrCodeSvg: string, generatedPassword: ?string, status: string} $regenActive */
        $regenActive = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ACTIVE', $regenActive['status']);
        self::assertNull($regenActive['generatedPassword']);
        self::assertNotSame($generated['accessUrl'], $regenActive['accessUrl']);
        self::assertNotSame($generated['qrCodeSvg'], $regenActive['qrCodeSvg']);
        self::assertSame($passwordHashBeforeRegenerate, $this->fetchPasswordHash($interviewId));

        // 5. Revoke -> 200 transitioning to REVOKED; second revoke -> 409; reset-password while revoked -> 409
        $client->request('POST', '/api/interviews/'.$interviewId.'/access/revoke', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{status: string, revokedAt: ?string} $revoked */
        $revoked = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('REVOKED', $revoked['status']);
        self::assertNotNull($revoked['revokedAt']);

        $client->request('POST', '/api/interviews/'.$interviewId.'/access/revoke', server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertProblemCode($client->getResponse(), 409, 'interview_access_not_active');

        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access/reset-password', [
            'password' => 'ShouldNotWork#123',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertProblemCode($client->getResponse(), 409, 'interview_access_not_active');

        // 6. Regenerate from REVOKED with new explicit password -> reactivates, replaces password hash, preserves interview
        $regenPassword = 'RegeneratedSecret#2026';
        $futureExpiry = '2099-06-01T12:00:00+00:00';
        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access/regenerate', [
            'password' => $regenPassword,
            'expiresAt' => $futureExpiry,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        /** @var array{accessUrl: string, qrCodeSvg: string, generatedPassword: ?string, status: string, expiresAt: ?string} $regenFromRevoked */
        $regenFromRevoked = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ACTIVE', $regenFromRevoked['status']);
        self::assertNull($regenFromRevoked['generatedPassword']);
        self::assertSame($futureExpiry, $regenFromRevoked['expiresAt']);
        self::assertNotSame($regenActive['accessUrl'], $regenFromRevoked['accessUrl']);
        self::assertNotSame($passwordHashBeforeRegenerate, $this->fetchPasswordHash($interviewId));

        $this->assertSecretsAbsentFromDatabase($interviewId, [
            basename($regenActive['accessUrl']),
            basename($regenFromRevoked['accessUrl']),
            $regenPassword,
        ]);

        // Verify GET /api/interviews/{id} still has exact frozen questions intact and ACTIVE access
        $client->request('GET', '/api/interviews/'.$interviewId, server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{access: array{status: string}, questions: list<array<string, mixed>>} $afterRegenInterview */
        $afterRegenInterview = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ACTIVE', $afterRegenInterview['access']['status']);
        self::assertSame($initialInterview['questions'], $afterRegenInterview['questions']);

        // 7. GET /api/interviews/{id}/access/events -> lists all 6 events without leaking secrets
        $client->request('GET', '/api/interviews/'.$interviewId.'/access/events', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        $rawEventsJson = (string) $client->getResponse()->getContent();
        /** @var list<array{eventType: string, actorIdentifier: ?string, actorRole: ?string}> $events */
        $events = json_decode($rawEventsJson, true, 512, \JSON_THROW_ON_ERROR);

        $eventTypes = array_column($events, 'eventType');
        self::assertContains('ACCESS_GENERATED', $eventTypes);
        self::assertContains('PASSWORD_RESET', $eventTypes);
        self::assertContains('ACCESS_REVOKED', $eventTypes);
        self::assertContains('ACCESS_REGENERATED', $eventTypes);
        self::assertCount(6, $events);

        foreach ([$plainToken1, $plainPassword1, $explicitResetPassword, $regenPassword] as $secret) {
            self::assertStringNotContainsString($secret, $rawEventsJson);
        }
    }

    public function testGenerateWithExplicitPasswordReturnsNullGeneratedPasswordAndRejectsInactiveLifecycleOps(): void
    {
        $client = self::createClient();
        $interviewId = $this->createInterview($client, 'Bob Front', 'FRONT', 'S1 2026');

        // Before access exists: reset-password, revoke, regenerate all return 409
        foreach (['/reset-password', '/revoke', '/regenerate'] as $suffix) {
            $client->request(
                'POST',
                '/api/interviews/'.$interviewId.'/access'.$suffix,
                server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
                content: '{}',
            );
            self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
            $this->assertProblemCode($client->getResponse(), 409, 'interview_access_not_active');
        }

        // Generate with explicit password -> 201 and generatedPassword === null
        $explicitPassword = 'LeadProvidedPassword#1';
        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access', [
            'password' => $explicitPassword,
            'expiresAt' => '2099-12-31T23:59:59+00:00',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{generatedPassword: ?string, status: string, expiresAt: ?string, accessUrl: string} $generated */
        $generated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertNull($generated['generatedPassword']);
        self::assertSame('ACTIVE', $generated['status']);
        self::assertSame('2099-12-31T23:59:59+00:00', $generated['expiresAt']);
        $this->assertSecretsAbsentFromDatabase($interviewId, [$explicitPassword, basename($generated['accessUrl'])]);

        // Expire access in DB and verify reset-password fails with 409
        self::getContainer()->get(Connection::class)->executeStatement(
            "UPDATE interview_accesses SET expires_at = '2020-01-01 00:00:00+00' WHERE interview_id = :id",
            ['id' => $interviewId],
        );
        $client->request(
            'POST',
            '/api/interviews/'.$interviewId.'/access/reset-password',
            server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
            content: '{}',
        );
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertProblemCode($client->getResponse(), 409, 'interview_access_not_active');
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidAccessPayloads')]
    public function testValidationErrorsReturn422(string $endpointSuffix, array $payload, string $expectedCode): void
    {
        $client = self::createClient();
        $interviewId = $this->createInterview($client, 'Validation Collab', 'BACK', 'S1 2026');

        if ('' !== $endpointSuffix) {
            // Ensure access exists first for reset-password / regenerate validation checks
            $client->request(
                'POST',
                '/api/interviews/'.$interviewId.'/access',
                server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
                content: '{}',
            );
            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        }

        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access'.$endpointSuffix, $payload, self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertProblemCode($client->getResponse(), 422, $expectedCode);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function provideInvalidAccessPayloads(): iterable
    {
        yield 'generate empty password' => ['', ['password' => ''], 'validation_failed'];
        yield 'generate whitespace password' => ['', ['password' => '        '], 'validation_failed'];
        yield 'generate too short password' => ['', ['password' => 'short7!'], 'validation_failed'];
        yield 'generate non-ISO expiresAt' => ['', ['expiresAt' => '2099-01-01'], 'validation_failed'];
        yield 'generate past expiresAt' => ['', ['expiresAt' => '2020-01-01T00:00:00+00:00'], 'invalid_access_expiration'];
        yield 'reset-password empty password' => ['/reset-password', ['password' => ''], 'validation_failed'];
        yield 'reset-password too short password' => ['/reset-password', ['password' => '1234567'], 'validation_failed'];
        yield 'regenerate past expiresAt' => ['/regenerate', ['expiresAt' => '2020-01-01T00:00:00+00:00'], 'invalid_access_expiration'];
    }

    public function testUnknownOrInvalidInterviewIdReturns404Or400OnAllAccessEndpoints(): void
    {
        $client = self::createClient();
        $missingId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';

        foreach ([
            ['POST', '/api/interviews/'.$missingId.'/access'],
            ['POST', '/api/interviews/'.$missingId.'/access/reset-password'],
            ['POST', '/api/interviews/'.$missingId.'/access/revoke'],
            ['POST', '/api/interviews/'.$missingId.'/access/regenerate'],
            ['GET', '/api/interviews/'.$missingId.'/access/events'],
        ] as [$method, $uri]) {
            $client->request(
                $method,
                $uri,
                server: 'POST' === $method
                    ? array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS)
                    : self::LEAD_HEADERS,
                content: 'POST' === $method ? '{}' : null,
            );
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
            $this->assertProblemCode($client->getResponse(), 404, 'interview_not_found');
        }

        $client->request('GET', '/api/interviews/not-a-uuid/access/events', server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertProblemCode($client->getResponse(), 400, 'invalid_interview_id');
    }

    private function createInterview(KernelBrowser $client, string $name, string $profile, string $period): string
    {
        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => $name,
            'profile' => $profile,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $collaborator */
        $collaborator = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $collaborator['id'],
            'period' => $period,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $interview */
        $interview = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $this->interviewIdsToClean[] = $interview['id'];

        return $interview['id'];
    }

    /**
     * @param list<string> $secrets
     */
    private function assertSecretsAbsentFromDatabase(string $interviewId, array $secrets): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $accessRow = $connection->fetchAssociative(
            'SELECT token_hash, password_hash FROM interview_accesses WHERE interview_id = :id',
            ['id' => $interviewId],
        );
        self::assertIsArray($accessRow);
        $accessDump = json_encode($accessRow, \JSON_THROW_ON_ERROR);

        $eventRows = $connection->fetchAllAssociative(
            'SELECT event_type, actor_identifier, actor_role, metadata FROM interview_access_events WHERE interview_id = :id',
            ['id' => $interviewId],
        );
        $eventsDump = json_encode($eventRows, \JSON_THROW_ON_ERROR);

        foreach ($secrets as $secret) {
            self::assertNotSame('', $secret);
            self::assertStringNotContainsString($secret, $accessDump);
            self::assertStringNotContainsString($secret, $eventsDump);
        }
    }

    private function fetchPasswordHash(string $interviewId): string
    {
        $hash = self::getContainer()->get(Connection::class)->fetchOne(
            'SELECT password_hash FROM interview_accesses WHERE interview_id = :id',
            ['id' => $interviewId],
        );
        self::assertIsString($hash);

        return $hash;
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
}
