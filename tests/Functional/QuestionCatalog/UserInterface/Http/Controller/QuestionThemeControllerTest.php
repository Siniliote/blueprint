<?php

declare(strict_types=1);

namespace App\Tests\Functional\QuestionCatalog\UserInterface\Http\Controller;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class QuestionThemeControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'question_theme:create,question_theme:read,question_theme:update,question:create,question:read,question:update',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    public function testQuestionThemeCrudHideShowAndNoQuestionLoss(): void
    {
        $client = self::createClient();

        // 1. Create theme A
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => '  Architecture Backend  ',
            'displayOrder' => 2,
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, name: string, status: string, displayOrder: int, createdAt: string, updatedAt: string} $themeA */
        $themeA = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Architecture Backend', $themeA['name']);
        self::assertSame('VISIBLE', $themeA['status']);
        self::assertSame(2, $themeA['displayOrder']);
        self::assertResponseHeaderSame('location', '/api/question-themes/'.$themeA['id']);

        // 2. Duplicate normalized name (case & extra whitespace insensitive) -> 409 RFC 9457
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => 'architecture   BACKEND',
            'displayOrder' => 3,
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string, instance: string} $conflict */
        $conflict = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/question-theme-name-already-exists', $conflict['type']);
        self::assertSame(409, $conflict['status']);
        self::assertSame('question_theme_name_already_exists', $conflict['code']);
        self::assertStringStartsWith('urn:uuid:', $conflict['instance']);

        // 3. Create theme B (lower displayOrder -> sorted first)
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => 'Frontend Core',
            'displayOrder' => 1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, name: string} $themeB */
        $themeB = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        // Attach a question to theme A to verify hiding does NOT lose questions
        $client->jsonRequest('POST', '/api/questions', [
            'themeId' => $themeA['id'],
            'label' => 'Explain CAP theorem',
            'roleTarget' => 'BACK',
            'required' => true,
            'displayOrder' => 1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $question */
        $question = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        // 4. List all themes -> ordered by displayOrder ASC
        $client->request('GET', '/api/question-themes', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string, name: string, status: string, displayOrder: int}> $listed */
        $listed = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([$themeB['id'], $themeA['id']], array_column($listed, 'id'));

        // 5. Get single theme
        $client->request('GET', '/api/question-themes/'.$themeA['id'], server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{id: string, name: string} $fetched */
        $fetched = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($themeA['id'], $fetched['id']);
        self::assertSame('Architecture Backend', $fetched['name']);

        // 6a. Case-only rename keeping own normalized name succeeds (no false 409)
        $client->jsonRequest('PUT', '/api/question-themes/'.$themeA['id'], [
            'name' => 'ARCHITECTURE BACKEND',
            'displayOrder' => 2,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{name: string, displayOrder: int} $caseRenamed */
        $caseRenamed = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ARCHITECTURE BACKEND', $caseRenamed['name']);
        self::assertSame(2, $caseRenamed['displayOrder']);

        // 6b. Rename + reorder theme A to a new name
        $client->jsonRequest('PUT', '/api/question-themes/'.$themeA['id'], [
            'name' => 'Architecture & Distributed Systems',
            'displayOrder' => 0,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{name: string, displayOrder: int} $updated */
        $updated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Architecture & Distributed Systems', $updated['name']);
        self::assertSame(0, $updated['displayOrder']);

        // Duplicate name on PUT against theme B -> 409
        $client->jsonRequest('PUT', '/api/question-themes/'.$themeA['id'], [
            'name' => '  FRONTEND   core ',
            'displayOrder' => 0,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        // 7. Hide theme A -> status becomes HIDDEN, attached question still exists
        $client->request('POST', '/api/question-themes/'.$themeA['id'].'/hide', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{status: string} $hidden */
        $hidden = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('HIDDEN', $hidden['status']);

        $client->request('GET', '/api/questions/'.$question['id'], server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{id: string, themeId: string, status: string} $attachedQuestion */
        $attachedQuestion = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($question['id'], $attachedQuestion['id']);
        self::assertSame($themeA['id'], $attachedQuestion['themeId']);
        self::assertSame('ACTIVE', $attachedQuestion['status']);

        $countInDb = self::getContainer()->get(Connection::class)->fetchOne(
            'SELECT COUNT(*) FROM questions WHERE theme_id = :themeId',
            ['themeId' => $themeA['id']],
        );
        self::assertSame(1, is_numeric($countInDb) ? (int) $countInDb : 0);

        // 8. Filter list by ?status=VISIBLE and ?status=HIDDEN
        $client->request('GET', '/api/question-themes?status=VISIBLE', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string}> $visibleList */
        $visibleList = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([$themeB['id']], array_column($visibleList, 'id'));

        $client->request('GET', '/api/question-themes?status=HIDDEN', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string}> $hiddenList */
        $hiddenList = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([$themeA['id']], array_column($hiddenList, 'id'));

        // 9. Show theme A again
        $client->request('POST', '/api/question-themes/'.$themeA['id'].'/show', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{status: string} $shown */
        $shown = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('VISIBLE', $shown['status']);
    }

    #[DataProvider('provideInvalidListStatusQueries')]
    public function testListRejectsInvalidStatusQueryWith422(string $queryString): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/question-themes'.$queryString, server: self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string} $problem */
        $problem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(422, $problem['status']);
        self::assertSame('validation_failed', $problem['code']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidListStatusQueries(): iterable
    {
        yield 'unknown status INVALID' => ['?status=INVALID'];
        yield 'empty status' => ['?status='];
        yield 'lowercase visible' => ['?status=visible'];
    }

    public function testValidationInvalidIdNotFoundAndMethodNotAllowed(): void
    {
        $client = self::createClient();

        // Invalid payload -> 422
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => '   ',
            'displayOrder' => -1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string, errors: list<array{pointer: string}>} $validation */
        $validation = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(422, $validation['status']);
        self::assertSame('validation_failed', $validation['code']);
        self::assertSame(['/name', '/displayOrder'], array_column($validation['errors'], 'pointer'));

        // Name too long (>120 chars) -> 422
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => str_repeat('a', 121),
            'displayOrder' => 0,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        // Invalid UUID -> 400
        $client->request('GET', '/api/question-themes/not-a-uuid', server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string} $invalidId */
        $invalidId = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/invalid-theme-id', $invalidId['type']);
        self::assertSame(400, $invalidId['status']);
        self::assertSame('invalid_theme_id', $invalidId['code']);

        // Non-existent UUID -> 404
        $missingId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';
        $client->request('GET', '/api/question-themes/'.$missingId, server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string} $notFound */
        $notFound = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/question-theme-not-found', $notFound['type']);
        self::assertSame(404, $notFound['status']);
        self::assertSame('question_theme_not_found', $notFound['code']);

        // No DELETE route -> 405
        $client->request('DELETE', '/api/question-themes/'.$missingId, server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        self::assertResponseHasHeader('allow');
    }

    public function testUnicodeExpandingThemeNamePersistsWithout422Or500(): void
    {
        $client = self::createClient();
        $unicodeName = str_repeat('İ', 120);

        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => $unicodeName,
            'displayOrder' => 0,
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, name: string} $created */
        $created = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($unicodeName, $created['name']);

        // Duplicate submission still conflicts with 409
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => $unicodeName,
            'displayOrder' => 1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }
}
