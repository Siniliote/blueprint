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
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class SearchQuestionsControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'question:read',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    public function testEmptyJsonBodyReturnsStrictContractAndDeterministicDefaultOrder(): void
    {
        $client = self::createClient();
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');

        $theme = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a01'),
            ThemeName::fromString('Architecture'),
            DisplayOrder::fromInt(1),
            $now,
        );
        $qHigh = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a12'),
            $theme,
            QuestionLabel::fromString('Tied order high id'),
            RoleTarget::BACK,
            true,
            DisplayOrder::fromInt(1),
            $now,
        );
        $qLow = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a11'),
            $theme,
            QuestionLabel::fromString('Tied order low id'),
            RoleTarget::ALL,
            false,
            DisplayOrder::fromInt(1),
            $now,
        );
        $this->seed([$theme, $qHigh, $qLow]);

        $client->request(
            'POST',
            '/api/questions/search',
            server: array_merge(['CONTENT_TYPE' => 'application/json'], self::LEAD_HEADERS),
            content: '{}',
        );
        self::assertResponseIsSuccessful();

        /** @var array{items: list<array{id: string, themeName: string, themeStatus: string, label: string}>, total: int} $body */
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(['items', 'total'], array_keys($body));
        self::assertSame(2, $body['total']);
        self::assertSame([$qLow->id()->toString(), $qHigh->id()->toString()], array_column($body['items'], 'id'));
        self::assertSame('Architecture', $body['items'][0]['themeName']);
        self::assertSame('VISIBLE', $body['items'][0]['themeStatus']);
    }

    public function testFiltersSearchTextEscapingRoleTargetThemeStatusAndRequired(): void
    {
        $client = self::createClient();
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');

        $themeBack = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            ThemeName::fromString('Backend_Core'),
            DisplayOrder::fromInt(1),
            $now,
        );
        $themeFront = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02'),
            ThemeName::fromString('Frontend'),
            DisplayOrder::fromInt(2),
            $now,
        );

        $qSpecial = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11'),
            $themeBack,
            QuestionLabel::fromString('Explain 50%_off\\escape handling'),
            RoleTarget::BACK,
            true,
            DisplayOrder::fromInt(1),
            $now,
        );
        $qWildcardTrap = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12'),
            $themeBack,
            QuestionLabel::fromString('Explain 5000Xoffescape handling'),
            RoleTarget::ALL,
            false,
            DisplayOrder::fromInt(2),
            $now,
        );
        $qInactiveFront = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b13'),
            $themeFront,
            QuestionLabel::fromString('Legacy jQuery question'),
            RoleTarget::FRONT,
            false,
            DisplayOrder::fromInt(3),
            $now,
        );
        $qInactiveFront->deactivate($now);

        $this->seed([$themeBack, $themeFront, $qSpecial, $qWildcardTrap, $qInactiveFront]);

        // 1. searchText with literal %, _, \ matches ONLY the literal question (not wildcard trap)
        $escaped = $this->postSearch($client, ['query' => ['searchText' => '50%_off\\']]);
        self::assertSame(1, $escaped['total']);
        self::assertSame([$qSpecial->id()->toString()], array_column($escaped['items'], 'id'));

        // 2. searchText also matches theme name
        $byThemeName = $this->postSearch($client, ['query' => ['searchText' => 'Backend_Core']]);
        self::assertSame(2, $byThemeName['total']);

        // 3. Filter by roleTarget
        $backOnly = $this->postSearch($client, ['query' => ['roleTarget' => 'BACK']]);
        self::assertSame([$qSpecial->id()->toString()], array_column($backOnly['items'], 'id'));

        // 4. Filter by themeId
        $frontThemeOnly = $this->postSearch($client, ['query' => ['themeId' => $themeFront->id()->toString()]]);
        self::assertSame([$qInactiveFront->id()->toString()], array_column($frontThemeOnly['items'], 'id'));

        // 5. Filter by status
        $inactiveOnly = $this->postSearch($client, ['query' => ['status' => 'INACTIVE']]);
        self::assertSame([$qInactiveFront->id()->toString()], array_column($inactiveOnly['items'], 'id'));

        // 6. Filter by required=true and required=false
        $requiredTrue = $this->postSearch($client, ['query' => ['required' => true]]);
        self::assertSame([$qSpecial->id()->toString()], array_column($requiredTrue['items'], 'id'));

        $requiredFalse = $this->postSearch($client, ['query' => ['required' => false]]);
        self::assertSame(2, $requiredFalse['total']);
    }

    public function testSortingAndPaginationPreserveTotalWithoutOverlap(): void
    {
        $client = self::createClient();
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');
        $theme = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c01'),
            ThemeName::fromString('General'),
            DisplayOrder::fromInt(1),
            $now,
        );

        $qA = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c11'), $theme, QuestionLabel::fromString('Alpha'), RoleTarget::ALL, false, DisplayOrder::fromInt(3), $now);
        $qB = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c12'), $theme, QuestionLabel::fromString('Beta'), RoleTarget::BACK, true, DisplayOrder::fromInt(1), $now);
        $qC = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c13'), $theme, QuestionLabel::fromString('Charlie'), RoleTarget::FRONT, false, DisplayOrder::fromInt(2), $now);
        $this->seed([$theme, $qA, $qB, $qC]);

        // Sort by label DESC, page 1 & page 2 with limit 1
        $page1 = $this->postSearch($client, [
            'sorting' => 'label',
            'orderBy' => 'desc',
            'page' => 1,
            'limit' => 1,
        ]);
        $page2 = $this->postSearch($client, [
            'sorting' => 'label',
            'orderBy' => 'desc',
            'page' => 2,
            'limit' => 1,
        ]);

        self::assertSame(3, $page1['total']);
        self::assertSame(['Charlie'], array_column($page1['items'], 'label'));

        self::assertSame(3, $page2['total']);
        self::assertSame(['Beta'], array_column($page2['items'], 'label'));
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

        $client->jsonRequest('POST', '/api/questions/search', $payload, self::LEAD_HEADERS);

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
        yield 'empty themeId' => [['query' => ['themeId' => '']], '/query/themeId'];
        yield 'whitespace themeId' => [['query' => ['themeId' => '   ']], '/query/themeId'];
        yield 'invalid UUID themeId' => [['query' => ['themeId' => 'not-a-uuid']], '/query/themeId'];
        yield 'invalid roleTarget' => [['query' => ['roleTarget' => 'INVALID']], '/query/roleTarget'];
        yield 'invalid status' => [['query' => ['status' => 'INVALID']], '/query/status'];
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
     * @return array{items: list<array{id: string, themeId: string, themeName: string, themeStatus: string, label: string, roleTarget: string, required: bool, displayOrder: int, status: string}>, total: int}
     */
    private function postSearch(KernelBrowser $client, array $payload): array
    {
        $client->jsonRequest('POST', '/api/questions/search', $payload, self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        /** @var array{items: list<array{id: string, themeId: string, themeName: string, themeStatus: string, label: string, roleTarget: string, required: bool, displayOrder: int, status: string}>, total: int} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
