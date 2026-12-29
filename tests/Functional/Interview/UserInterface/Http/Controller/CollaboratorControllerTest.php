<?php

declare(strict_types=1);

namespace App\Tests\Functional\Interview\UserInterface\Http\Controller;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class CollaboratorControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'collaborator:create,collaborator:read',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    public function testCollaboratorCreateListFilterAndGet(): void
    {
        $client = self::createClient();

        // 1. Create collaborator Alice (BACK) with surrounding whitespace
        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => '  Alice   Martin  ',
            'profile' => 'BACK',
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, displayName: string, profile: string, active: bool, createdAt: string, updatedAt: string} $alice */
        $alice = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Alice   Martin', $alice['displayName']);
        self::assertSame('BACK', $alice['profile']);
        self::assertTrue($alice['active']);
        self::assertResponseHeaderSame('location', '/api/collaborators/'.$alice['id']);

        // 2. Duplicate normalized name (case & extra whitespace insensitive) -> 409 RFC 9457
        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => 'alice martin',
            'profile' => 'FRONT',
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string, instance: string} $conflict */
        $conflict = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/collaborator-name-already-exists', $conflict['type']);
        self::assertSame(409, $conflict['status']);
        self::assertSame('collaborator_name_already_exists', $conflict['code']);
        self::assertStringStartsWith('urn:uuid:', $conflict['instance']);

        // 3. Create collaborator Bob (FRONT)
        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => 'Bob Dupont',
            'profile' => 'FRONT',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, displayName: string, profile: string, active: bool} $bob */
        $bob = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Bob Dupont', $bob['displayName']);
        self::assertSame('FRONT', $bob['profile']);
        self::assertTrue($bob['active']);

        // Mark Bob inactive in DB to exercise ?active=true and ?active=false filters
        self::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE collaborators SET active = FALSE WHERE id = :id',
            ['id' => $bob['id']],
        );

        // 4. List all collaborators -> ordered by displayName ASC
        $client->request('GET', '/api/collaborators', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string, displayName: string, active: bool}> $all */
        $all = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([$alice['id'], $bob['id']], array_column($all, 'id'));

        // 5. Filter by ?active=true and ?active=false
        $client->request('GET', '/api/collaborators?active=true', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string, active: bool}> $activeList */
        $activeList = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([$alice['id']], array_column($activeList, 'id'));
        self::assertTrue($activeList[0]['active']);

        $client->request('GET', '/api/collaborators?active=false', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string, active: bool}> $inactiveList */
        $inactiveList = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([$bob['id']], array_column($inactiveList, 'id'));
        self::assertFalse($inactiveList[0]['active']);

        // 6. Get single collaborator by ID
        $client->request('GET', '/api/collaborators/'.$alice['id'], server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();
        /** @var array{id: string, displayName: string, profile: string, active: bool} $fetched */
        $fetched = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($alice['id'], $fetched['id']);
        self::assertSame('Alice   Martin', $fetched['displayName']);
        self::assertSame('BACK', $fetched['profile']);
        self::assertTrue($fetched['active']);
    }

    #[DataProvider('provideInvalidActiveQueries')]
    public function testListRejectsInvalidActiveQueryFailClosedWith422(string $queryString): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/collaborators'.$queryString, server: self::LEAD_HEADERS);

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
    public static function provideInvalidActiveQueries(): iterable
    {
        yield 'empty active query' => ['?active='];
        yield 'invalid maybe' => ['?active=maybe'];
        yield 'numeric 1' => ['?active=1'];
        yield 'uppercase TRUE' => ['?active=TRUE'];
    }

    public function testValidationInvalidIdNotFoundAndMethodNotAllowed(): void
    {
        $client = self::createClient();

        // Invalid payload -> 422
        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => '   ',
            'profile' => 'FULLSTACK',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string, errors: list<array{pointer: string}>} $validation */
        $validation = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(422, $validation['status']);
        self::assertSame('validation_failed', $validation['code']);
        self::assertSame(['/displayName', '/profile'], array_column($validation['errors'], 'pointer'));

        // DisplayName too long (>120 chars) -> 422
        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => str_repeat('a', 121),
            'profile' => 'BACK',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        // Invalid UUID -> 400
        $client->request('GET', '/api/collaborators/not-a-uuid', server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string} $invalidId */
        $invalidId = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/invalid-collaborator-id', $invalidId['type']);
        self::assertSame(400, $invalidId['status']);
        self::assertSame('invalid_collaborator_id', $invalidId['code']);

        // Non-existent UUID -> 404
        $missingId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';
        $client->request('GET', '/api/collaborators/'.$missingId, server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, status: int, code: string} $notFound */
        $notFound = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/collaborator-not-found', $notFound['type']);
        self::assertSame(404, $notFound['status']);
        self::assertSame('collaborator_not_found', $notFound['code']);

        // No DELETE route -> 405
        $client->request('DELETE', '/api/collaborators/'.$missingId, server: self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        self::assertResponseHasHeader('allow');
    }

    public function testUnicodeExpandingCollaboratorNamePersistsAndConflictsOnDuplicate(): void
    {
        $client = self::createClient();
        $unicodeName = str_repeat('İ', 120);

        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => $unicodeName,
            'profile' => 'BACK',
        ], self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{displayName: string} $created */
        $created = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($unicodeName, $created['displayName']);

        $client->jsonRequest('POST', '/api/collaborators', [
            'displayName' => $unicodeName,
            'profile' => 'FRONT',
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }
}
