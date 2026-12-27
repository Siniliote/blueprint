<?php

declare(strict_types=1);

namespace App\Tests\Functional\User\UserInterface\Http\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class UserControllerTest extends WebTestCase
{
    public function testUserCrudLifecycle(): void
    {
        $client = self::createClient();

        // 1. Create
        $client->jsonRequest('POST', '/api/users', [
            'email' => 'alice@example.com',
            'firstName' => 'Alice',
            'lastName' => 'Martin',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, email: string, firstName: string, lastName: string} $created */
        $created = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('alice@example.com', $created['email']);
        self::assertSame('Alice', $created['firstName']);
        self::assertSame('Martin', $created['lastName']);

        $userId = $created['id'];
        self::assertResponseHeaderSame('location', '/api/users/'.$userId);

        // 2. Duplicate email returns 409 Conflict (RFC 9457)
        $client->jsonRequest('POST', '/api/users', [
            'email' => 'ALICE@example.com',
            'firstName' => 'Other',
            'lastName' => 'User',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, title: string, status: int, code: string, detail: string, instance: string} $conflictProblem */
        $conflictProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/user-email-already-exists', $conflictProblem['type']);
        self::assertSame(409, $conflictProblem['status']);
        self::assertSame('user_email_already_exists', $conflictProblem['code']);
        self::assertStringStartsWith('urn:uuid:', $conflictProblem['instance']);

        // 3. List
        $client->request('GET', '/api/users');
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string}> $users */
        $users = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(1, $users);
        self::assertSame($userId, $users[0]['id']);

        // 4. Show
        $client->request('GET', '/api/users/'.$userId);
        self::assertResponseIsSuccessful();
        /** @var array{id: string, email: string} $fetched */
        $fetched = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($userId, $fetched['id']);

        // 5. Update
        $client->jsonRequest('PUT', '/api/users/'.$userId, [
            'email' => 'alice.updated@example.com',
            'firstName' => 'Alicia',
            'lastName' => 'Dupont',
        ]);
        self::assertResponseIsSuccessful();
        /** @var array{email: string, firstName: string, lastName: string} $updated */
        $updated = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('alice.updated@example.com', $updated['email']);
        self::assertSame('Alicia', $updated['firstName']);
        self::assertSame('Dupont', $updated['lastName']);

        // 6. Delete
        $client->request('DELETE', '/api/users/'.$userId);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        // 7. Show after delete returns 404
        $client->request('GET', '/api/users/'.$userId);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testValidationAndInvalidIdErrors(): void
    {
        $client = self::createClient();

        $client->jsonRequest('POST', '/api/users', [
            'email' => 'invalid-email',
            'firstName' => '',
            'lastName' => 'Martin',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, title: string, status: int, code: string, detail: string, instance: string, errors: list<array{pointer: string, detail: string, code?: string}>} $validationProblem */
        $validationProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/validation-failed', $validationProblem['type']);
        self::assertSame('Validation Failed', $validationProblem['title']);
        self::assertSame(422, $validationProblem['status']);
        self::assertSame('validation_failed', $validationProblem['code']);
        self::assertStringStartsWith('urn:uuid:', $validationProblem['instance']);
        self::assertCount(2, $validationProblem['errors']);
        self::assertSame('/email', $validationProblem['errors'][0]['pointer']);
        self::assertSame('invalid_email', $validationProblem['errors'][0]['code'] ?? null);
        self::assertSame('/firstName', $validationProblem['errors'][1]['pointer']);
        self::assertSame('not_blank', $validationProblem['errors'][1]['code'] ?? null);

        $client->request('GET', '/api/users/not-a-uuid');
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{type: string, title: string, status: int, code: string, detail: string, instance: string} $badRequestProblem */
        $badRequestProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/invalid-user-id', $badRequestProblem['type']);
        self::assertSame('Invalid User ID', $badRequestProblem['title']);
        self::assertSame(400, $badRequestProblem['status']);
        self::assertSame('invalid_user_id', $badRequestProblem['code']);
        self::assertStringStartsWith('urn:uuid:', $badRequestProblem['instance']);
    }

    public function testOpenApiDocumentationIsGenerated(): void
    {
        $client = self::createClient();
        $client->request('GET', '/api/doc.json');

        self::assertResponseIsSuccessful();
        /** @var array{paths: array<string, mixed>, components: array{schemas: array<string, mixed>}} $spec */
        $spec = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('/api/users', $spec['paths']);
        self::assertArrayHasKey('/api/users/{id}', $spec['paths']);
        self::assertArrayHasKey('UserView', $spec['components']['schemas']);
        self::assertArrayHasKey('ProblemDetailsSchema', $spec['components']['schemas']);
    }

    public function testHttpProtocolAndEdgeCaseProblemResponses(): void
    {
        $client = self::createClient();

        // Malformed JSON -> 400 RFC 9457
        $client->request('POST', '/api/users', server: ['CONTENT_TYPE' => 'application/json'], content: '{invalid json');
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string, instance: string} $malformedProblem */
        $malformedProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(400, $malformedProblem['status']);
        self::assertSame('bad_request', $malformedProblem['code']);
        self::assertStringStartsWith('urn:uuid:', $malformedProblem['instance']);

        // Unsupported Content-Type -> 415 RFC 9457
        $client->request('POST', '/api/users', server: ['CONTENT_TYPE' => 'text/plain'], content: 'plain text');
        self::assertResponseStatusCodeSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string} $unsupportedProblem */
        $unsupportedProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(415, $unsupportedProblem['status']);
        self::assertSame('unsupported_media_type', $unsupportedProblem['code']);

        // Method Not Allowed -> 405 RFC 9457 with Allow header
        $client->request('PATCH', '/api/users');
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        self::assertResponseHasHeader('allow');
        /** @var array{status: int, code: string} $methodNotAllowedProblem */
        $methodNotAllowedProblem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(405, $methodNotAllowedProblem['status']);
        self::assertSame('method_not_allowed', $methodNotAllowedProblem['code']);

        // Update / Delete non-existent user -> 404 RFC 9457
        $missingId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5f';
        $client->jsonRequest('PUT', '/api/users/'.$missingId, [
            'email' => 'missing@example.com',
            'firstName' => 'Missing',
            'lastName' => 'User',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string} $notFoundUpdate */
        $notFoundUpdate = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(404, $notFoundUpdate['status']);
        self::assertSame('user_not_found', $notFoundUpdate['code']);

        $client->request('DELETE', '/api/users/'.$missingId);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string} $notFoundDelete */
        $notFoundDelete = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(404, $notFoundDelete['status']);
        self::assertSame('user_not_found', $notFoundDelete['code']);

        // Update email collision with another user -> 409 RFC 9457
        $client->jsonRequest('POST', '/api/users', [
            'email' => 'first@example.com',
            'firstName' => 'First',
            'lastName' => 'User',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $client->jsonRequest('POST', '/api/users', [
            'email' => 'second@example.com',
            'firstName' => 'Second',
            'lastName' => 'User',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string} $secondUser */
        $secondUser = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $client->jsonRequest('PUT', '/api/users/'.$secondUser['id'], [
            'email' => 'first@example.com',
            'firstName' => 'Second',
            'lastName' => 'User',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        /** @var array{status: int, code: string} $updateConflict */
        $updateConflict = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(409, $updateConflict['status']);
        self::assertSame('user_email_already_exists', $updateConflict['code']);
    }
}
