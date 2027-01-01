<?php

declare(strict_types=1);

namespace App\Tests\Functional\QuestionCatalog\UserInterface\Http\Controller;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class QuestionCatalogAuthorizationMatrixTest extends WebTestCase
{
    private const string THEME_ID = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a01';
    private const string QUESTION_ID = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a11';

    private const string ALL_CATALOG_PERMISSIONS = 'question_theme:create,question_theme:read,question_theme:update,question:create,question:read,question:update,question_template:read';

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
        $this->seedBaselineCatalog();

        // 1. Anonymous (no X-Auth-Subject) -> 401
        $this->sendRequest($client, $method, $uri, $payload, []);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');

        // 2. Malformed X-Auth-Role values -> 401
        foreach (['', '   ', 'ADMIN', 'lead'] as $malformedRole) {
            $this->sendRequest($client, $method, $uri, $payload, [
                'HTTP_X_AUTH_SUBJECT' => 'actor@example.com',
                'HTTP_X_AUTH_PERMISSIONS' => self::ALL_CATALOG_PERMISSIONS,
                'HTTP_X_AUTH_ROLE' => $malformedRole,
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
            $this->assertProblemCode($client->getResponse(), 401, 'unauthorized');
        }

        // 3. Missing X-Auth-Role (with all RBAC permissions) -> 403
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'actor@example.com',
            'HTTP_X_AUTH_PERMISSIONS' => self::ALL_CATALOG_PERMISSIONS,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

        // 4. COLLABORATOR (with all RBAC permissions) -> 403
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'collab@example.com',
            'HTTP_X_AUTH_PERMISSIONS' => self::ALL_CATALOG_PERMISSIONS,
            'HTTP_X_AUTH_ROLE' => 'COLLABORATOR',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

        // 5. CTO (with all RBAC permissions) -> 403
        $this->sendRequest($client, $method, $uri, $payload, [
            'HTTP_X_AUTH_SUBJECT' => 'cto@example.com',
            'HTTP_X_AUTH_PERMISSIONS' => self::ALL_CATALOG_PERMISSIONS,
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

        // 7. LEAD with write permission ONLY (missing :read) on write endpoints -> 403 before DB commit
        if (null !== $writeOnlyPermission) {
            $themeCountBefore = $this->countRows('question_themes');
            $questionCountBefore = $this->countRows('questions');

            $this->sendRequest($client, $method, $uri, $payload, [
                'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
                'HTTP_X_AUTH_PERMISSIONS' => $writeOnlyPermission,
                'HTTP_X_AUTH_ROLE' => 'LEAD',
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
            $this->assertProblemCode($client->getResponse(), 403, 'forbidden');

            self::assertSame($themeCountBefore, $this->countRows('question_themes'));
            self::assertSame($questionCountBefore, $this->countRows('questions'));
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
        yield 'GET /api/question-themes' => [
            'GET',
            '/api/question-themes',
            null,
            'question_theme:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'GET /api/question-themes/{id}' => [
            'GET',
            '/api/question-themes/'.self::THEME_ID,
            null,
            'question_theme:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'POST /api/question-themes' => [
            'POST',
            '/api/question-themes',
            ['name' => 'New Theme', 'displayOrder' => 5],
            'question_theme:create,question_theme:read',
            'question_theme:create',
            Response::HTTP_CREATED,
        ];

        yield 'PUT /api/question-themes/{id}' => [
            'PUT',
            '/api/question-themes/'.self::THEME_ID,
            ['name' => 'Renamed Theme', 'displayOrder' => 3],
            'question_theme:update,question_theme:read',
            'question_theme:update',
            Response::HTTP_OK,
        ];

        yield 'POST /api/question-themes/{id}/hide' => [
            'POST',
            '/api/question-themes/'.self::THEME_ID.'/hide',
            null,
            'question_theme:update,question_theme:read',
            'question_theme:update',
            Response::HTTP_OK,
        ];

        yield 'POST /api/question-themes/{id}/show' => [
            'POST',
            '/api/question-themes/'.self::THEME_ID.'/show',
            null,
            'question_theme:update,question_theme:read',
            'question_theme:update',
            Response::HTTP_OK,
        ];

        yield 'GET /api/questions/{id}' => [
            'GET',
            '/api/questions/'.self::QUESTION_ID,
            null,
            'question:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'POST /api/questions' => [
            'POST',
            '/api/questions',
            [
                'themeId' => self::THEME_ID,
                'label' => 'New question',
                'roleTarget' => 'BACK',
                'required' => true,
                'displayOrder' => 2,
            ],
            'question:create,question:read',
            'question:create',
            Response::HTTP_CREATED,
        ];

        yield 'PUT /api/questions/{id}' => [
            'PUT',
            '/api/questions/'.self::QUESTION_ID,
            [
                'themeId' => self::THEME_ID,
                'label' => 'Updated question',
                'roleTarget' => 'ALL',
                'required' => false,
                'displayOrder' => 4,
            ],
            'question:update,question:read',
            'question:update',
            Response::HTTP_OK,
        ];

        yield 'POST /api/questions/{id}/deactivate' => [
            'POST',
            '/api/questions/'.self::QUESTION_ID.'/deactivate',
            null,
            'question:update,question:read',
            'question:update',
            Response::HTTP_OK,
        ];

        yield 'POST /api/questions/{id}/activate' => [
            'POST',
            '/api/questions/'.self::QUESTION_ID.'/activate',
            null,
            'question:update,question:read',
            'question:update',
            Response::HTTP_OK,
        ];

        yield 'POST /api/questions/search' => [
            'POST',
            '/api/questions/search',
            [],
            'question:read',
            null,
            Response::HTTP_OK,
        ];

        yield 'GET /api/question-templates/{profile}/preview' => [
            'GET',
            '/api/question-templates/BACK/preview',
            null,
            'question_template:read',
            null,
            Response::HTTP_OK,
        ];
    }

    private function seedBaselineCatalog(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');

        $theme = QuestionTheme::create(
            ThemeId::fromString(self::THEME_ID),
            ThemeName::fromString('Baseline Theme'),
            DisplayOrder::fromInt(1),
            $now,
        );
        $question = Question::create(
            QuestionId::fromString(self::QUESTION_ID),
            $theme,
            QuestionLabel::fromString('Baseline Question'),
            RoleTarget::ALL,
            true,
            DisplayOrder::fromInt(1),
            $now,
        );

        $em->persist($theme);
        $em->persist($question);
        $em->flush();
        $em->clear();
    }

    /**
     * @param ?array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    private function sendRequest(
        \Symfony\Bundle\FrameworkBundle\KernelBrowser $client,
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
}
