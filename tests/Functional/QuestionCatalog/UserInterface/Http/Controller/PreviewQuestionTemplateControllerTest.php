<?php

declare(strict_types=1);

namespace App\Tests\Functional\QuestionCatalog\UserInterface\Http\Controller;

use App\QuestionCatalog\Application\Query\TemplatePreviewFinderInterface;
use App\QuestionCatalog\Domain\ValueObject\RoleTemplateSnapshot;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class PreviewQuestionTemplateControllerTest extends WebTestCase
{
    private const array LEAD_HEADERS = [
        'HTTP_X_AUTH_SUBJECT' => 'lead@example.com',
        'HTTP_X_AUTH_PERMISSIONS' => 'question_theme:create,question_theme:read,question_theme:update,question:create,question:read,question:update,question_template:read',
        'HTTP_X_AUTH_ROLE' => 'LEAD',
    ];

    public function testPreviewFiltersByProfileStatusThemeVisibilityAndReappearsWhenShown(): void
    {
        $client = self::createClient();

        // Create two themes: Theme 1 (order 1) and Theme 2 (order 2, will be hidden then shown)
        $theme1Id = $this->createTheme($client, 'Architecture', 1);
        $theme2Id = $this->createTheme($client, 'Operations', 2);

        // Theme 1 questions: ALL, BACK, FRONT, INACTIVE
        $qAllId = $this->createQuestion($client, $theme1Id, 'Explain SOLID', 'ALL', true, 1);
        $qBackId = $this->createQuestion($client, $theme1Id, 'Explain PostgreSQL MVCC', 'BACK', true, 2);
        $qFrontId = $this->createQuestion($client, $theme1Id, 'Explain DOM reflow', 'FRONT', false, 3);
        $qInactiveId = $this->createQuestion($client, $theme1Id, 'Deactivated question', 'ALL', false, 0);
        $client->request('POST', '/api/questions/'.$qInactiveId.'/deactivate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // Theme 2 questions: one ACTIVE (ALL), one INACTIVE (ALL)
        $qHiddenThemeActiveId = $this->createQuestion($client, $theme2Id, 'Explain observability', 'ALL', true, 1);
        $qHiddenThemeInactiveId = $this->createQuestion($client, $theme2Id, 'Old ops question', 'ALL', false, 2);
        $client->request('POST', '/api/questions/'.$qHiddenThemeInactiveId.'/deactivate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // Hide Theme 2
        $client->request('POST', '/api/question-themes/'.$theme2Id.'/hide', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // Preview BACK -> includes ONLY qAll + qBack (excludes FRONT, INACTIVE, and HIDDEN theme)
        $backPreview = $this->getPreview($client, 'BACK');
        self::assertSame('BACK', $backPreview['profile']);
        self::assertSame(2, $backPreview['totalQuestions']);
        self::assertSame([$qAllId, $qBackId], array_column($backPreview['questions'], 'questionId'));

        // Preview FRONT -> includes ONLY qAll + qFront (excludes BACK, INACTIVE, and HIDDEN theme)
        $frontPreview = $this->getPreview($client, 'FRONT');
        self::assertSame('FRONT', $frontPreview['profile']);
        self::assertSame(2, $frontPreview['totalQuestions']);
        self::assertSame([$qAllId, $qFrontId], array_column($frontPreview['questions'], 'questionId'));

        // Show Theme 2 again -> its ACTIVE question reappears, its INACTIVE question stays excluded
        $client->request('POST', '/api/question-themes/'.$theme2Id.'/show', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        $backPreviewAfterShow = $this->getPreview($client, 'BACK');
        self::assertSame(3, $backPreviewAfterShow['totalQuestions']);
        self::assertSame([$qAllId, $qBackId, $qHiddenThemeActiveId], array_column($backPreviewAfterShow['questions'], 'questionId'));

        $frontPreviewAfterShow = $this->getPreview($client, 'FRONT');
        self::assertSame(3, $frontPreviewAfterShow['totalQuestions']);
        self::assertSame([$qAllId, $qFrontId, $qHiddenThemeActiveId], array_column($frontPreviewAfterShow['questions'], 'questionId'));
    }

    public function testCapturedRoleTemplateSnapshotRemainsFrozenAfterCatalogMutations(): void
    {
        $client = self::createClient();

        $theme1Id = $this->createTheme($client, 'Architecture', 1);
        $theme2Id = $this->createTheme($client, 'Databases', 2);

        $q1Id = $this->createQuestion($client, $theme1Id, 'Initial label Q1', 'BACK', true, 1);
        $q2Id = $this->createQuestion($client, $theme1Id, 'Initial label Q2', 'ALL', false, 2);
        $q3Id = $this->createQuestion($client, $theme2Id, 'Database question Q3', 'BACK', true, 1);

        // Capture both a Domain RoleTemplateSnapshot AND an HTTP preview BEFORE catalog mutations
        $container = self::getContainer();
        $previewFinder = $container->get(TemplatePreviewFinderInterface::class);
        $clock = $container->get(ClockInterface::class);

        $frozenSnapshot = new RoleTemplateSnapshot(
            profile: TemplateProfile::BACK,
            capturedAt: $clock->now(),
            questions: $previewFinder->findActiveQuestionsForProfile(TemplateProfile::BACK),
        );
        $frozenPreview = $this->getPreview($client, 'BACK');

        self::assertSame(3, $frozenSnapshot->totalQuestions());
        self::assertSame(3, $frozenPreview['totalQuestions']);

        // Mutate catalog:
        // 1) Update Q1 label and displayOrder
        $client->jsonRequest('PUT', '/api/questions/'.$q1Id, [
            'themeId' => $theme1Id,
            'label' => 'Renamed label Q1',
            'roleTarget' => 'BACK',
            'required' => false,
            'displayOrder' => 99,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // 2) Rename and reorder Theme 1
        $client->jsonRequest('PUT', '/api/question-themes/'.$theme1Id, [
            'name' => 'Architecture v2',
            'displayOrder' => 10,
        ], self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // 3) Deactivate Q2
        $client->request('POST', '/api/questions/'.$q2Id.'/deactivate', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // 4) Hide Theme 2 (excludes Q3)
        $client->request('POST', '/api/question-themes/'.$theme2Id.'/hide', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        // Assert frozen Domain snapshot is strictly unchanged
        self::assertSame(3, $frozenSnapshot->totalQuestions());
        self::assertSame($q1Id, $frozenSnapshot->questions[0]->questionId->toString());
        self::assertSame('Architecture', $frozenSnapshot->questions[0]->themeName);
        self::assertSame(1, $frozenSnapshot->questions[0]->themeDisplayOrder);
        self::assertSame('Initial label Q1', $frozenSnapshot->questions[0]->label);
        self::assertTrue($frozenSnapshot->questions[0]->required);
        self::assertSame(1, $frozenSnapshot->questions[0]->displayOrder);
        self::assertSame($q2Id, $frozenSnapshot->questions[1]->questionId->toString());
        self::assertSame($q3Id, $frozenSnapshot->questions[2]->questionId->toString());

        // Assert frozen HTTP preview is unchanged
        self::assertSame(['Initial label Q1', 'Initial label Q2', 'Database question Q3'], array_column($frozenPreview['questions'], 'label'));

        // Fresh preview reflects all mutations (only Q1 remains, with updated label/theme/order)
        $freshPreview = $this->getPreview($client, 'BACK');
        self::assertSame(1, $freshPreview['totalQuestions']);
        self::assertSame($q1Id, $freshPreview['questions'][0]['questionId']);
        self::assertSame('Architecture v2', $freshPreview['questions'][0]['themeName']);
        self::assertSame(10, $freshPreview['questions'][0]['themeDisplayOrder']);
        self::assertSame('Renamed label Q1', $freshPreview['questions'][0]['label']);
        self::assertFalse($freshPreview['questions'][0]['required']);
        self::assertSame(99, $freshPreview['questions'][0]['displayOrder']);
    }

    #[DataProvider('provideInvalidTemplateProfilePaths')]
    public function testInvalidTemplateProfileReturns400ProblemDetails(string $rawProfileSegment): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/question-templates/'.$rawProfileSegment.'/preview', server: self::LEAD_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        /** @var array{type: string, status: int, code: string, instance: string} $problem */
        $problem = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringEndsWith('/problems/invalid-template-profile', $problem['type']);
        self::assertSame(400, $problem['status']);
        self::assertSame('invalid_template_profile', $problem['code']);
        self::assertStringStartsWith('urn:uuid:', $problem['instance']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidTemplateProfilePaths(): iterable
    {
        yield 'ALL' => ['ALL'];
        yield 'UNKNOWN' => ['UNKNOWN'];
        yield 'encoded whitespace' => ['%20'];
        yield 'lowercase back' => ['back'];
        yield 'lowercase front' => ['front'];
    }

    public function testOpenApiSpecificationExposesQuestionCatalogEndpoints(): void
    {
        $client = self::createClient();
        $client->request('GET', '/api/doc.json');

        self::assertResponseIsSuccessful();
        /** @var array{paths: array<string, mixed>, components: array{schemas: array<string, mixed>}} $spec */
        $spec = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('/api/question-themes', $spec['paths']);
        self::assertArrayHasKey('/api/question-themes/{id}', $spec['paths']);
        self::assertArrayHasKey('/api/question-themes/{id}/hide', $spec['paths']);
        self::assertArrayHasKey('/api/question-themes/{id}/show', $spec['paths']);
        self::assertArrayHasKey('/api/questions', $spec['paths']);
        self::assertArrayHasKey('/api/questions/{id}', $spec['paths']);
        self::assertArrayHasKey('/api/questions/{id}/activate', $spec['paths']);
        self::assertArrayHasKey('/api/questions/{id}/deactivate', $spec['paths']);
        self::assertArrayHasKey('/api/questions/search', $spec['paths']);
        self::assertArrayHasKey('/api/question-templates/{profile}/preview', $spec['paths']);
        self::assertArrayHasKey('RoleTemplatePreviewResponse', $spec['components']['schemas']);
    }

    private function createTheme(KernelBrowser $client, string $name, int $displayOrder): string
    {
        $client->jsonRequest('POST', '/api/question-themes', [
            'name' => $name,
            'displayOrder' => $displayOrder,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        /** @var array{id: string} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded['id'];
    }

    private function createQuestion(
        KernelBrowser $client,
        string $themeId,
        string $label,
        string $roleTarget,
        bool $required,
        int $displayOrder,
    ): string {
        $client->jsonRequest('POST', '/api/questions', [
            'themeId' => $themeId,
            'label' => $label,
            'roleTarget' => $roleTarget,
            'required' => $required,
            'displayOrder' => $displayOrder,
        ], self::LEAD_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        /** @var array{id: string} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded['id'];
    }

    /**
     * @return array{profile: string, capturedAt: string, totalQuestions: int, questions: list<array{questionId: string, themeId: string, themeName: string, themeDisplayOrder: int, label: string, roleTarget: string, required: bool, displayOrder: int}>}
     */
    private function getPreview(KernelBrowser $client, string $profile): array
    {
        $client->request('GET', '/api/question-templates/'.$profile.'/preview', server: self::LEAD_HEADERS);
        self::assertResponseIsSuccessful();

        /** @var array{profile: string, capturedAt: string, totalQuestions: int, questions: list<array{questionId: string, themeId: string, themeName: string, themeDisplayOrder: int, label: string, roleTarget: string, required: bool, displayOrder: int}>} $decoded */
        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
