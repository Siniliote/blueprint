<?php

declare(strict_types=1);

namespace App\Tests\Functional\Interview\UserInterface\Http\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * @phpstan-import-type Params from DriverManager
 */
final class CollaboratorAccessUnlockAndInterviewTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'collaborator:create,collaborator:read,interview:create,interview:read,interview_access:create,interview_access:update,interview_access:read,question_theme:create,question_theme:read,question:create,question:read',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    private const string TEST_CLIENT_IP = '198.51.100.77';

    /** @var list<string> */
    private array $interviewIdsToClean = [];

    protected function tearDown(): void
    {
        if (self::$booted) {
            self::getContainer()->get('cache.rate_limiter')->clear();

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
                $cleanupConnection->executeStatement(
                    "DELETE FROM interview_access_events WHERE interview_id IS NULL AND metadata->>'clientIp' = :ip",
                    ['ip' => self::TEST_CLIENT_IP],
                );
            } finally {
                $cleanupConnection->close();
                $this->interviewIdsToClean = [];
            }
        }

        parent::tearDown();
    }

    public function testUnauthenticatedCollaboratorGets401AndZeroInterviewData(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/collaborator/interview');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');
        self::assertStringNotContainsString('questions', (string) $client->getResponse()->getContent());

        foreach (['', 'Bearer ', 'Basic dXNlcjpwYXNz'] as $malformed) {
            $client->request('GET', '/api/collaborator/interview', server: [
                'HTTP_AUTHORIZATION' => $malformed,
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
            $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');
        }
    }

    public function testUnlockUnknownTokenWrongPasswordBruteforce429RetryAfterAndSuccessAudit(): void
    {
        $client = self::createClient();
        $this->clearRateLimiterCache();

        [$interviewId] = $this->seedInterviewWithQuestions($client, 'Alice Bruteforce', 'BACK', 'S1 2026');
        $password = 'StrongSecret#2026';
        $accessToken = $this->generateAccess($client, $interviewId, $password);

        // 1. Unknown token -> uniform 401 unauthorized (RFC 9457)
        $client->jsonRequest('POST', '/api/interview-access/nonexistent-token-xyz/unlock', [
            'password' => $password,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');
        /** @var array{detail: string} $unknownProblem */
        $unknownProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Authentication failed.', $unknownProblem['detail']);

        // 2. Wrong passwords 1..4 -> uniform 401 unauthorized + ACCESS_AUTH_FAILED persisted despite rollback
        $wrongPassword = 'WrongPassword#999';
        for ($attempt = 1; $attempt <= 4; ++$attempt) {
            $client->jsonRequest('POST', '/api/interview-access/'.$accessToken.'/unlock', [
                'password' => $wrongPassword,
            ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
            $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');
            /** @var array{detail: string} $wrongProblem */
            $wrongProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame('Authentication failed.', $wrongProblem['detail']);
        }

        // 3. 5th wrong password hits threshold (5 / 15 min) -> 429 too_many_requests + Retry-After >= 1 + ACCESS_AUTH_BLOCKED
        $client->jsonRequest('POST', '/api/interview-access/'.$accessToken.'/unlock', [
            'password' => $wrongPassword,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        $this->assertProblemCode($client->getResponse(), 429, 'too_many_requests');
        $retryAfter = $client->getResponse()->headers->get('Retry-After');
        self::assertNotNull($retryAfter);
        self::assertGreaterThanOrEqual(1, (int) $retryAfter);

        // 4. Subsequent attempt even with valid password stays blocked in 429 + Retry-After
        $client->jsonRequest('POST', '/api/interview-access/'.$accessToken.'/unlock', [
            'password' => $password,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        $this->assertProblemCode($client->getResponse(), 429, 'too_many_requests');
        self::assertGreaterThanOrEqual(1, (int) $client->getResponse()->headers->get('Retry-After'));

        // 5. After rate-limiter window resets -> valid password unlocks with 200 + Cache-Control: no-store
        $this->clearRateLimiterCache();
        $client->jsonRequest('POST', '/api/interview-access/'.$accessToken.'/unlock', [
            'password' => $password,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));

        /** @var array{accessToken: string, tokenType: string, expiresAt: string, absoluteExpiresAt: string} $unlocked */
        $unlocked = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Bearer', $unlocked['tokenType']);
        self::assertNotSame('', $unlocked['accessToken']);
        self::assertNotSame('', $unlocked['expiresAt']);
        self::assertNotSame('', $unlocked['absoluteExpiresAt']);

        // 6. Lead view now exposes non-null lastCollaboratorAccessedAt
        $client->request('GET', '/api/interviews/'.$interviewId, server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{lastCollaboratorAccessedAt: ?string} $leadView */
        $leadView = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertNotNull($leadView['lastCollaboratorAccessedAt']);

        // 7. Audit events expose ACCESS_GENERATED, ACCESS_AUTH_FAILED, ACCESS_AUTH_BLOCKED, ACCESS_AUTH_SUCCEEDED with ZERO secrets
        $client->request('GET', '/api/interviews/'.$interviewId.'/access/events', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        $rawEvents = (string) $client->getResponse()->getContent();
        /** @var list<array{eventType: string}> $events */
        $events = json_decode($rawEvents, true, 512, \JSON_THROW_ON_ERROR);
        $types = array_column($events, 'eventType');

        self::assertContains('ACCESS_GENERATED', $types);
        self::assertContains('ACCESS_AUTH_FAILED', $types);
        self::assertContains('ACCESS_AUTH_BLOCKED', $types);
        self::assertContains('ACCESS_AUTH_SUCCEEDED', $types);

        foreach ([$accessToken, $password, $wrongPassword, $unlocked['accessToken']] as $secret) {
            self::assertStringNotContainsString($secret, $rawEvents);
        }
    }

    public function testTightCollaboratorConsultationPreparationAnswerIsolationAndStatusLock(): void
    {
        $client = self::createClient();
        $this->clearRateLimiterCache();

        [$aliceInterviewId, $aliceEntryIds] = $this->seedInterviewWithQuestions($client, 'Alice Tight', 'BACK', 'S1 2026', 3);
        [$bobInterviewId, $bobEntryIds] = $this->seedInterviewWithQuestions($client, 'Bob Other', 'FRONT', 'S1 2026', 1);

        // Seed sensitive Lead notes & drafts on Alice's 3 entries across NONE / DRAFT / SHARED
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement(
            "UPDATE interview_question_entries SET lead_feedback_visibility = 'NONE', lead_feedback_draft = 'CONFIDENTIAL_DRAFT_1', private_note = 'PRIVATE_LEAD_NOTE_1' WHERE id = :id",
            ['id' => $aliceEntryIds[0]],
        );
        $connection->executeStatement(
            "UPDATE interview_question_entries SET lead_feedback_visibility = 'DRAFT', lead_feedback_draft = 'CONFIDENTIAL_DRAFT_2', private_note = 'PRIVATE_LEAD_NOTE_2' WHERE id = :id",
            ['id' => $aliceEntryIds[1]],
        );
        $connection->executeStatement(
            "UPDATE interview_question_entries SET lead_feedback_visibility = 'SHARED', lead_feedback_draft = 'CONFIDENTIAL_DRAFT_3', lead_feedback_shared = 'Great technical growth', private_note = 'PRIVATE_LEAD_NOTE_3' WHERE id = :id",
            ['id' => $aliceEntryIds[2]],
        );

        $aliceAccessToken = $this->generateAccess($client, $aliceInterviewId, 'AlicePass#2026');
        $aliceBearer = $this->unlockAndGetBearer($client, $aliceAccessToken, 'AlicePass#2026');

        // 1. GET /api/collaborator/interview returns ONLY Alice's interview with strict tightness
        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$aliceBearer]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));

        $rawContent = (string) $client->getResponse()->getContent();
        /** @var array{interviewId: string, collaboratorName: string, status: string, questions: list<array{entryId: string, answer: ?string, feedbackStatus: string, sharedFeedback: ?string}>} $view */
        $view = json_decode($rawContent, true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($aliceInterviewId, $view['interviewId']);
        self::assertSame('Alice Tight', $view['collaboratorName']);
        self::assertSame('PREPARATION', $view['status']);
        self::assertCount(3, $view['questions']);

        self::assertSame('NONE', $view['questions'][0]['feedbackStatus']);
        self::assertNull($view['questions'][0]['sharedFeedback']);
        self::assertSame('IN_PROGRESS', $view['questions'][1]['feedbackStatus']);
        self::assertNull($view['questions'][1]['sharedFeedback']);
        self::assertSame('SHARED', $view['questions'][2]['feedbackStatus']);
        self::assertSame('Great technical growth', $view['questions'][2]['sharedFeedback']);

        foreach ([
            'CONFIDENTIAL_DRAFT_1',
            'CONFIDENTIAL_DRAFT_2',
            'CONFIDENTIAL_DRAFT_3',
            'PRIVATE_LEAD_NOTE_1',
            'PRIVATE_LEAD_NOTE_2',
            'PRIVATE_LEAD_NOTE_3',
            'leadFeedbackDraft',
            'privateNote',
            'Bob Other',
            $bobInterviewId,
        ] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $rawContent);
        }

        // 2. PUT answer on Alice's entry in PREPARATION -> 200 and visible on both Collaborator and Lead views
        $client->jsonRequest('PUT', '/api/collaborator/interview/entries/'.$aliceEntryIds[0].'/answer', [
            'answer' => 'My detailed preparation answer',
        ], ['HTTP_AUTHORIZATION' => 'Bearer '.$aliceBearer]);
        self::assertResponseIsSuccessful();
        /** @var array{entryId: string, answer: ?string} $updatedEntry */
        $updatedEntry = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($aliceEntryIds[0], $updatedEntry['entryId']);
        self::assertSame('My detailed preparation answer', $updatedEntry['answer']);

        $client->request('GET', '/api/interviews/'.$aliceInterviewId, server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{questions: list<array{id: string, collaboratorAnswer: ?string}>} $leadAfterAnswer */
        $leadAfterAnswer = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('My detailed preparation answer', $leadAfterAnswer['questions'][0]['collaboratorAnswer']);

        // 3. PUT answer on Bob's entry using Alice's Bearer -> 404 interview_entry_not_found (strict isolation)
        $client->jsonRequest('PUT', '/api/collaborator/interview/entries/'.$bobEntryIds[0].'/answer', [
            'answer' => 'Cross-interview hijack attempt',
        ], ['HTTP_AUTHORIZATION' => 'Bearer '.$aliceBearer]);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertProblemCode($client->getResponse(), 404, 'interview_entry_not_found');

        // 4. Non-PREPARATION states (IN_PROGRESS and CLOSED) reject answer edits with 409 interview_not_editable
        foreach (['IN_PROGRESS', 'CLOSED'] as $lockedStatus) {
            $connection->executeStatement(
                'UPDATE interviews SET status = :status WHERE id = :id',
                ['status' => $lockedStatus, 'id' => $aliceInterviewId],
            );
            $client->jsonRequest('PUT', '/api/collaborator/interview/entries/'.$aliceEntryIds[0].'/answer', [
                'answer' => 'Late edit',
            ], ['HTTP_AUTHORIZATION' => 'Bearer '.$aliceBearer]);
            self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
            $this->assertProblemCode($client->getResponse(), 409, 'interview_not_editable');
        }
    }

    public function testImmediateRevocationOnResetPasswordRegenerateLogoutAndRevoke(): void
    {
        $client = self::createClient();
        $this->clearRateLimiterCache();

        [$interviewId, $entryIds] = $this->seedInterviewWithQuestions($client, 'Alice Revoke', 'BACK', 'S1 2026', 1);
        $password1 = 'InitialPass#2026';
        $accessToken1 = $this->generateAccess($client, $interviewId, $password1);
        $bearer1 = $this->unlockAndGetBearer($client, $accessToken1, $password1);

        // Save an answer so we verify preservation across regenerate & revoke
        $client->jsonRequest('PUT', '/api/collaborator/interview/entries/'.$entryIds[0].'/answer', [
            'answer' => 'Preserved answer across lifecycle',
        ], ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer1]);
        self::assertResponseIsSuccessful();

        // 1. Reset password -> old password fails (401) AND bearer1 fails immediately (401); new password unlocks
        $password2 = 'ResetPass#2026';
        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access/reset-password', [
            'password' => $password2,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer1]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->jsonRequest('POST', '/api/interview-access/'.$accessToken1.'/unlock', [
            'password' => $password1,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $bearer2 = $this->unlockAndGetBearer($client, $accessToken1, $password2);
        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer2]);
        self::assertResponseIsSuccessful();

        // 2. Regenerate -> old link AND bearer2 fail immediately (401); new link unlocks and preserves answer
        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access/regenerate', [], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{accessUrl: string} $regenerated */
        $regenerated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $accessToken2 = basename($regenerated['accessUrl']);

        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer2]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->jsonRequest('POST', '/api/interview-access/'.$accessToken1.'/unlock', [
            'password' => $password2,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $bearer3 = $this->unlockAndGetBearer($client, $accessToken2, $password2);
        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer3]);
        self::assertResponseIsSuccessful();
        /** @var array{questions: list<array{answer: ?string}>} $afterRegen */
        $afterRegen = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Preserved answer across lifecycle', $afterRegen['questions'][0]['answer']);

        // 3. Logout -> 204, then bearer3 fails immediately (401)
        $client->request('POST', '/api/collaborator/interview/logout', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer3]);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer3]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // 4. Revoke -> unlock AND active bearer4 fail immediately (401); Lead interview data intact
        $bearer4 = $this->unlockAndGetBearer($client, $accessToken2, $password2);
        $client->request('POST', '/api/interviews/'.$interviewId.'/access/revoke', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer4]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->jsonRequest('POST', '/api/interview-access/'.$accessToken2.'/unlock', [
            'password' => $password2,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->request('GET', '/api/interviews/'.$interviewId, server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{questions: list<array{collaboratorAnswer: ?string}>} $leadIntact */
        $leadIntact = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Preserved answer across lifecycle', $leadIntact['questions'][0]['collaboratorAnswer']);
    }

    public function testSessionSlidingAndAbsoluteTtlWithMockedClock(): void
    {
        self::mockTime('2026-03-01T10:00:00+00:00');
        $client = self::createClient();
        $this->clearRateLimiterCache();

        [$interviewId] = $this->seedInterviewWithQuestions($client, 'Alice Clock', 'BACK', 'S1 2026', 1);
        $password = 'ClockPass#2026';
        $accessToken = $this->generateAccess($client, $interviewId, $password);

        // Unlock at T0 (10:00): sliding expires at 10:30, absolute at 12:00
        $bearer1 = $this->unlockAndGetBearer($client, $accessToken, $password);

        // Activity at T+20 min (10:20) extends sliding TTL to 10:50
        self::mockTime('2026-03-01T10:20:00+00:00');
        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer1]);
        self::assertResponseIsSuccessful();

        // T+40 min (10:40) still 200 (extends sliding TTL to 11:10)
        self::mockTime('2026-03-01T10:40:00+00:00');
        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer1]);
        self::assertResponseIsSuccessful();

        // Inactivity of 31 min (11:11) -> 401
        self::mockTime('2026-03-01T11:11:00+00:00');
        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer1]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // New session at 12:00 -> touch every 25 min up to 13:55 (all 200), then 14:01 (> 2h absolute) -> 401
        self::mockTime('2026-03-01T12:00:00+00:00');
        $bearer2 = $this->unlockAndGetBearer($client, $accessToken, $password);

        foreach ([
            '2026-03-01T12:25:00+00:00',
            '2026-03-01T12:50:00+00:00',
            '2026-03-01T13:15:00+00:00',
            '2026-03-01T13:40:00+00:00',
            '2026-03-01T13:55:00+00:00',
        ] as $activeInstant) {
            self::mockTime($activeInstant);
            $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer2]);
            self::assertResponseIsSuccessful();
        }

        // Absolute TTL exceeded at T+2h01m (14:01) despite activity 6 min earlier
        self::mockTime('2026-03-01T14:01:00+00:00');
        $client->request('GET', '/api/collaborator/interview', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer2]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testAntiElevationAndCrossRoleCompartmentalization(): void
    {
        $client = self::createClient();
        $this->clearRateLimiterCache();

        [$interviewId, $entryIds] = $this->seedInterviewWithQuestions($client, 'Alice Security', 'BACK', 'S1 2026', 1);
        $accessToken = $this->generateAccess($client, $interviewId, 'SecPass#2026');
        $bearer = $this->unlockAndGetBearer($client, $accessToken, 'SecPass#2026');

        // 1. Combining Authorization: Bearer with X-Auth-Role or X-Auth-Subject -> 401
        $client->request('GET', '/api/collaborator/interview', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$bearer,
            'HTTP_X_AUTH_ROLE' => 'LEAD',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->request('GET', '/api/collaborator/interview', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$bearer,
            'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // 2. Authenticated Collaborator calling Lead endpoints -> 403
        $collabAuth = ['HTTP_AUTHORIZATION' => 'Bearer '.$bearer];
        foreach ([
            ['GET', '/api/interviews/'.$interviewId, null],
            ['POST', '/api/interviews/search', '{}'],
            ['GET', '/api/collaborators', null],
            ['GET', '/api/question-themes', null],
            ['POST', '/api/questions/search', '{}'],
        ] as [$method, $uri, $content]) {
            $client->request(
                $method,
                $uri,
                server: null !== $content ? array_merge(['CONTENT_TYPE' => 'application/json'], $collabAuth) : $collabAuth,
                content: $content,
            );
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
            $this->assertProblemCode($client->getResponse(), 403, 'forbidden');
        }

        // 3. LEAD or CTO calling Collaborator endpoints -> 403
        foreach (['LEAD', 'CTO'] as $role) {
            $headers = [
                'HTTP_X_AUTH_SUBJECT' => strtolower($role).'@example.com',
                'HTTP_X_AUTH_PERMISSIONS' => 'collaborator_interview:read,collaborator_interview:update',
                'HTTP_X_AUTH_ROLE' => $role,
            ];

            $client->request('GET', '/api/collaborator/interview', server: $headers);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

            $client->jsonRequest('PUT', '/api/collaborator/interview/entries/'.$entryIds[0].'/answer', [
                'answer' => 'Forbidden',
            ], $headers);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

            $client->request('POST', '/api/collaborator/interview/logout', server: $headers);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        }
    }

    /**
     * @return array{string, list<string>}
     */
    private function seedInterviewWithQuestions(
        KernelBrowser $client,
        string $collaboratorName,
        string $profile,
        string $period,
        int $questionCount = 1,
    ): array {
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => 'Theme for '.$collaboratorName,
            'displayOrder' => 1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $theme */
        $theme = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        for ($i = 1; $i <= $questionCount; ++$i) {
            $client->jsonRequest('POST', '/api/questions', [
                'themeId' => $theme['id'],
                'label' => sprintf('Question %d for %s', $i, $collaboratorName),
                'roleTarget' => 'ALL',
                'required' => 1 === $i,
                'displayOrder' => $i,
            ], self::LEAD_HEADERS);
            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        }

        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => $collaboratorName,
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
        /** @var array{id: string, questions: list<array{id: string}>} $interview */
        $interview = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $this->interviewIdsToClean[] = $interview['id'];

        return [$interview['id'], array_column($interview['questions'], 'id')];
    }

    private function generateAccess(KernelBrowser $client, string $interviewId, string $password): string
    {
        $client->jsonRequest('POST', '/api/interviews/'.$interviewId.'/access', [
            'password' => $password,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{accessUrl: string} $generated */
        $generated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return basename($generated['accessUrl']);
    }

    private function unlockAndGetBearer(KernelBrowser $client, string $accessToken, string $password): string
    {
        $client->jsonRequest('POST', '/api/interview-access/'.$accessToken.'/unlock', [
            'password' => $password,
        ], ['REMOTE_ADDR' => self::TEST_CLIENT_IP]);
        self::assertResponseIsSuccessful();
        /** @var array{accessToken: string} $unlocked */
        $unlocked = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $unlocked['accessToken'];
    }

    private function clearRateLimiterCache(): void
    {
        self::getContainer()->get('cache.rate_limiter')->clear();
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
