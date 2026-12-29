<?php

declare(strict_types=1);

namespace App\Tests\Functional\QuestionCatalog\UserInterface\Http\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class QuestionControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'question_theme:create,question_theme:read,question:create,question:read,question:update',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    public function testQuestionCrudDeactivateActivateAndNoPhysicalDeletion(): void
    {
        $client = self::createClient();

        // Create two themes
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => 'Backend',
            'displayOrder' => 1,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $theme1 */
        $theme1 = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => 'Frontend',
            'displayOrder' => 2,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $theme2 */
        $theme2 = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        // 1. Create question
        $client->jsonRequest('POST', '/api/questions', [
            'themeId' => $theme1['id'],
            'label' => '  Explain SQL isolation levels  ',
            'roleTarget' => 'BACK',
            'required' => true,
            'displayOrder' => 10,
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, themeId: string, themeName: string, label: string, roleTarget: string, required: bool, displayOrder: int, status: string} $created */
        $created = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($theme1['id'], $created['themeId']);
        self::assertSame('Backend', $created['themeName']);
        self::assertSame('Explain SQL isolation levels', $created['label']);
        self::assertSame('BACK', $created['roleTarget']);
        self::assertTrue($created['required']);
        self::assertSame(10, $created['displayOrder']);
        self::assertSame('ACTIVE', $created['status']);
        self::assertResponseHeaderSame('location', '/api/questions/'.$created['id']);

        // 2. Get question
        $client->request('GET', '/api/questions/'.$created['id'], server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{id: string, label: string} $fetched */
        $fetched = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($created['id'], $fetched['id']);
        self::assertSame('Explain SQL isolation levels', $fetched['label']);

        // 3. Update question (label, theme, roleTarget, required, displayOrder)
        $client->jsonRequest('PUT', '/api/questions/'.$created['id'], [
            'themeId' => $theme2['id'],
            'label' => 'Explain event loop in browsers',
            'roleTarget' => 'FRONT',
            'required' => false,
            'displayOrder' => 4,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{themeId: string, themeName: string, label: string, roleTarget: string, required: bool, displayOrder: int, status: string} $updated */
        $updated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($theme2['id'], $updated['themeId']);
        self::assertSame('Frontend', $updated['themeName']);
        self::assertSame('Explain event loop in browsers', $updated['label']);
        self::assertSame('FRONT', $updated['roleTarget']);
        self::assertFalse($updated['required']);
        self::assertSame(4, $updated['displayOrder']);
        self::assertSame('ACTIVE', $updated['status']);

        // 4. Deactivate question -> status INACTIVE, row preserved in DB
        $client->request('POST', '/api/questions/'.$created['id'].'/deactivate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{status: string} $deactivated */
        $deactivated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('INACTIVE', $deactivated['status']);

        $dbStatus = self::getContainer()->get(Connection::class)->fetchOne(
            'SELECT status FROM questions WHERE id = :id',
            ['id' => $created['id']],
        );
        self::assertSame('INACTIVE', $dbStatus);

        // 5. Activate question -> status ACTIVE
        $client->request('POST', '/api/questions/'.$created['id'].'/activate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{status: string} $activated */
        $activated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ACTIVE', $activated['status']);

        // 6. No DELETE route -> 405 Method Not Allowed
        $client->request('DELETE', '/api/questions/'.$created['id'], server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        self::assertResponseHasHeader('allow');
    }

    public function testNotFoundInvalidIdAndValidationErrors(): void
    {
        $client = self::createClient();
        $missingThemeId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b98';
        $missingQuestionId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';

        // Unknown theme on create -> 404 question_theme_not_found
        $client->jsonRequest('POST', '/api/questions', [
            'themeId' => $missingThemeId,
            'label' => 'Valid question',
            'roleTarget' => 'ALL',
            'required' => false,
            'displayOrder' => 0,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{code: string, status: int} $missingTheme */
        $missingTheme = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(404, $missingTheme['status']);
        self::assertSame('question_theme_not_found', $missingTheme['code']);

        // Unknown question on get -> 404 question_not_found
        $client->request('GET', '/api/questions/'.$missingQuestionId, server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        /** @var array{code: string, status: int} $missingQuestion */
        $missingQuestion = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(404, $missingQuestion['status']);
        self::assertSame('question_not_found', $missingQuestion['code']);

        // Invalid UUID on get -> 400 invalid_question_id
        $client->request('GET', '/api/questions/not-a-uuid', server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        /** @var array{code: string, status: int} $invalidId */
        $invalidId = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(400, $invalidId['status']);
        self::assertSame('invalid_question_id', $invalidId['code']);

        // Validation failure on create -> 422
        $client->jsonRequest('POST', '/api/questions', [
            'themeId' => 'not-a-uuid',
            'label' => '   ',
            'roleTarget' => 'INVALID',
            'required' => false,
            'displayOrder' => -2,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{code: string, status: int, errors: list<array{pointer: string}>} $validation */
        $validation = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(422, $validation['status']);
        self::assertSame('validation_failed', $validation['code']);
        self::assertSame(['/themeId', '/label', '/roleTarget', '/displayOrder'], array_column($validation['errors'], 'pointer'));
    }
}
