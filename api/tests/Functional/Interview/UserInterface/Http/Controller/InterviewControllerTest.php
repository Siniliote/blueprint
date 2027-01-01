<?php

declare(strict_types=1);

namespace App\Tests\Functional\Interview\UserInterface\Http\Controller;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class InterviewControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'collaborator:create,collaborator:read,interview:create,interview:read,question_theme:create,question_theme:read,question_theme:update,question:create,question:read,question:update',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    public function testOpenGetDuplicatePeriodValidationAndErrors(): void
    {
        $client = self::createClient();

        // Create collaborator
        $collaborator = $this->createCollaborator($client, 'Alice Back', 'BACK');

        // 1. Open interview -> 201 + Location + INACTIVE access + PREPARATION status
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $collaborator['id'],
            'period' => '  S1   2026  ',
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, collaboratorId: string, collaboratorName: string, collaboratorProfile: string, period: string, status: string, templateCapturedAt: string, lastCollaboratorAccessedAt: ?string, access: array{status: string, expiresAt: ?string, revokedAt: ?string, lastAccessedAt: ?string}, questions: list<mixed>} $opened */
        $opened = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($collaborator['id'], $opened['collaboratorId']);
        self::assertSame('Alice Back', $opened['collaboratorName']);
        self::assertSame('BACK', $opened['collaboratorProfile']);
        self::assertSame('S1   2026', $opened['period']);
        self::assertSame('PREPARATION', $opened['status']);
        self::assertNull($opened['lastCollaboratorAccessedAt']);
        self::assertSame('INACTIVE', $opened['access']['status']);
        self::assertNull($opened['access']['expiresAt']);
        self::assertNull($opened['access']['revokedAt']);
        self::assertNull($opened['access']['lastAccessedAt']);
        self::assertResponseHeaderSame('location', '/api/interviews/'.$opened['id']);

        // 2. GET /api/interviews/{id} -> 200
        $client->request('GET', '/api/interviews/'.$opened['id'], server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{id: string, period: string, access: array{status: string}} $fetched */
        $fetched = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($opened['id'], $fetched['id']);
        self::assertSame('S1   2026', $fetched['period']);
        self::assertSame('INACTIVE', $fetched['access']['status']);

        // 3. Duplicate (collaborator, period) with normalized case/whitespace variant -> 409 RFC 9457
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $collaborator['id'],
            'period' => 's1 2026',
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string, instance: string} $conflict */
        $conflict = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/interview-already-exists-for-period', $conflict['type']);
        self::assertSame(409, $conflict['status']);
        self::assertSame('interview_already_exists_for_period', $conflict['code']);
        self::assertStringStartsWith('urn:uuid:', $conflict['instance']);

        // 4. Unknown collaborator -> 404 RFC 9457
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99',
            'period' => 'S1 2026',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string} $collabNotFound */
        $collabNotFound = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/collaborator-not-found', $collabNotFound['type']);
        self::assertSame(404, $collabNotFound['status']);
        self::assertSame('collaborator_not_found', $collabNotFound['code']);

        // 5. Invalid payload -> 422 RFC 9457
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => 'not-a-uuid',
            'period' => '   ',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string, errors: list<array{pointer: string}>} $validation */
        $validation = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(422, $validation['status']);
        self::assertSame('validation_failed', $validation['code']);
        self::assertSame(['/collaboratorId', '/period'], array_column($validation['errors'], 'pointer'));

        // Period > 64 chars -> 422
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $collaborator['id'],
            'period' => str_repeat('a', 65),
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        // 6. GET invalid UUID -> 400
        $client->request('GET', '/api/interviews/not-a-uuid', server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string} $invalidId */
        $invalidId = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/invalid-interview-id', $invalidId['type']);
        self::assertSame(400, $invalidId['status']);
        self::assertSame('invalid_interview_id', $invalidId['code']);

        // 7. GET missing UUID -> 404
        $client->request('GET', '/api/interviews/01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b98', server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string} $notFound */
        $notFound = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/interview-not-found', $notFound['type']);
        self::assertSame(404, $notFound['status']);
        self::assertSame('interview_not_found', $notFound['code']);

        // 8. Unicode expanding period (64 'İ' -> 128 chars normalized) persists and conflicts on duplicate
        $unicodePeriod = str_repeat('İ', 64);
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $collaborator['id'],
            'period' => $unicodePeriod,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $collaborator['id'],
            'period' => $unicodePeriod,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testTemplateFreezingIsolatesOpenedInterviewsFromSubsequentCatalogMutations(): void
    {
        $client = self::createClient();

        // 1. Build QuestionCatalog via F1 HTTP endpoints
        $themeCore = $this->createTheme($client, 'Core Engineering', 1);
        $themeCraft = $this->createTheme($client, 'Craft & Quality', 2);
        $themeHidden = $this->createTheme($client, 'Hidden Theme', 0);
        $client->request('POST', '/api/question-themes/'.$themeHidden['id'].'/hide', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        $qAll = $this->createQuestion($client, $themeCore['id'], 'How do you handle technical debt?', 'ALL', true, 1);
        $qBack = $this->createQuestion($client, $themeCore['id'], 'Explain PostgreSQL indexing', 'BACK', true, 2);
        $qFront = $this->createQuestion($client, $themeCore['id'], 'Explain browser rendering pipeline', 'FRONT', false, 2);
        $qCraftAll = $this->createQuestion($client, $themeCraft['id'], 'How do you write maintainable tests?', 'ALL', false, 1);
        $qInactive = $this->createQuestion($client, $themeCore['id'], 'Deprecated question', 'ALL', true, 0);
        $client->request('POST', '/api/questions/'.$qInactive['id'].'/deactivate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        $this->createQuestion($client, $themeHidden['id'], 'Hidden theme question', 'ALL', true, 0);

        // 2. Create BACK and FRONT collaborators
        $backCollab = $this->createCollaborator($client, 'Alice Back', 'BACK');
        $frontCollab = $this->createCollaborator($client, 'Bob Front', 'FRONT');

        // 3. Open one BACK interview and one FRONT interview
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $backCollab['id'],
            'period' => 'S1 2026',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, questions: list<array{id: string, sourceQuestionId: string, sourceThemeId: string, themeName: string, themeDisplayOrder: int, label: string, roleTarget: string, required: bool, displayOrder: int, collaboratorAnswer: ?string, leadFeedbackDraft: ?string, leadFeedbackShared: ?string, leadFeedbackVisibility: string, privateNote: ?string}>} $backInterview */
        $backInterview = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $frontCollab['id'],
            'period' => 'S1 2026',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, questions: list<array{id: string, sourceQuestionId: string, sourceThemeId: string, themeName: string, themeDisplayOrder: int, label: string, roleTarget: string, required: bool, displayOrder: int, collaboratorAnswer: ?string, leadFeedbackDraft: ?string, leadFeedbackShared: ?string, leadFeedbackVisibility: string, privateNote: ?string}>} $frontInterview */
        $frontInterview = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        // Assert initial frozen questions match ALL + BACK / ALL + FRONT
        self::assertSame(
            [
                'How do you handle technical debt?',
                'Explain PostgreSQL indexing',
                'How do you write maintainable tests?',
            ],
            array_column($backInterview['questions'], 'label'),
        );
        self::assertSame(
            [
                'How do you handle technical debt?',
                'Explain browser rendering pipeline',
                'How do you write maintainable tests?',
            ],
            array_column($frontInterview['questions'], 'label'),
        );

        // Verify F3 defaults on frozen entries
        foreach ($backInterview['questions'] as $question) {
            self::assertNull($question['collaboratorAnswer']);
            self::assertNull($question['leadFeedbackDraft']);
            self::assertNull($question['leadFeedbackShared']);
            self::assertSame('NONE', $question['leadFeedbackVisibility']);
            self::assertNull($question['privateNote']);
        }

        $expectedBackSnapshot = $backInterview['questions'];
        $expectedFrontSnapshot = $frontInterview['questions'];

        // 4. Mutate QuestionCatalog via F1 endpoints after interviews were opened:
        // - Rename & reorder themeCore
        $client->jsonRequest('PUT', '/api/question-themes/'.$themeCore['id'], [
            'name' => 'Core Engineering Renamed',
            'displayOrder' => 99,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // - Update qAll label, required, displayOrder
        $client->jsonRequest('PUT', '/api/questions/'.$qAll['id'], [
            'themeId' => $themeCore['id'],
            'label' => 'MUTATED technical debt label',
            'roleTarget' => 'ALL',
            'required' => false,
            'displayOrder' => 50,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // - Deactivate qBack and qFront
        $client->request('POST', '/api/questions/'.$qBack['id'].'/deactivate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        $client->request('POST', '/api/questions/'.$qFront['id'].'/deactivate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // - Hide themeCraft
        $client->request('POST', '/api/question-themes/'.$themeCraft['id'].'/hide', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // - Add a brand-new active question in themeCore
        $this->createQuestion($client, $themeCore['id'], 'Brand new post-freeze question', 'ALL', true, 1);

        // 5. Re-fetch opened interviews -> frozen questions MUST remain 100% identical
        $client->request('GET', '/api/interviews/'.$backInterview['id'], server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{questions: list<array<string, mixed>>} $refetchedBack */
        $refetchedBack = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($expectedBackSnapshot, $refetchedBack['questions']);

        $client->request('GET', '/api/interviews/'.$frontInterview['id'], server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{questions: list<array<string, mixed>>} $refetchedFront */
        $refetchedFront = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($expectedFrontSnapshot, $refetchedFront['questions']);

        // 6. Opening a NEW interview on S2 2026 reflects the mutated catalog, while S1 2026 stays frozen
        $client->jsonRequest('POST', '/api/interviews', [
            'collaboratorId' => $backCollab['id'],
            'period' => 'S2 2026',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{questions: list<array{themeName: string, label: string}>} $s2Back */
        $s2Back = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(
            ['Brand new post-freeze question', 'MUTATED technical debt label'],
            array_column($s2Back['questions'], 'label'),
        );
        self::assertSame(
            ['Core Engineering Renamed', 'Core Engineering Renamed'],
            array_column($s2Back['questions'], 'themeName'),
        );
    }

    /**
     * @return array{id: string, displayName: string, profile: string}
     */
    private function createCollaborator(KernelBrowser $client, string $name, string $profile): array
    {
        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => $name,
            'profile' => $profile,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        /** @var array{id: string, displayName: string, profile: string} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @return array{id: string, name: string}
     */
    private function createTheme(KernelBrowser $client, string $name, int $displayOrder): array
    {
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => $name,
            'displayOrder' => $displayOrder,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        /** @var array{id: string, name: string} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @return array{id: string, label: string}
     */
    private function createQuestion(
        KernelBrowser $client,
        string $themeId,
        string $label,
        string $roleTarget,
        bool $required,
        int $displayOrder,
    ): array {
        $client->jsonRequest('POST', '/api/questions', [
            'themeId' => $themeId,
            'label' => $label,
            'roleTarget' => $roleTarget,
            'required' => $required,
            'displayOrder' => $displayOrder,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        /** @var array{id: string, label: string} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
