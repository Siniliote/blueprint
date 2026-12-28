<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Application;

use App\QuestionCatalog\Application\Command\ActivateQuestionCommand;
use App\QuestionCatalog\Application\Command\ActivateQuestionHandler;
use App\QuestionCatalog\Application\Command\CreateQuestionCommand;
use App\QuestionCatalog\Application\Command\CreateQuestionHandler;
use App\QuestionCatalog\Application\Command\CreateQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\CreateQuestionThemeHandler;
use App\QuestionCatalog\Application\Command\DeactivateQuestionCommand;
use App\QuestionCatalog\Application\Command\DeactivateQuestionHandler;
use App\QuestionCatalog\Application\Command\HideQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\HideQuestionThemeHandler;
use App\QuestionCatalog\Application\Command\RenameQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\RenameQuestionThemeHandler;
use App\QuestionCatalog\Application\Command\ShowQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\ShowQuestionThemeHandler;
use App\QuestionCatalog\Application\Command\UpdateQuestionCommand;
use App\QuestionCatalog\Application\Command\UpdateQuestionHandler;
use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\QuestionCatalog\Application\DTO\QuestionView;
use App\QuestionCatalog\Application\Query\GetQuestionHandler;
use App\QuestionCatalog\Application\Query\GetQuestionQuery;
use App\QuestionCatalog\Application\Query\GetQuestionThemeHandler;
use App\QuestionCatalog\Application\Query\GetQuestionThemeQuery;
use App\QuestionCatalog\Application\Query\ListQuestionThemesHandler;
use App\QuestionCatalog\Application\Query\ListQuestionThemesQuery;
use App\QuestionCatalog\Application\Query\PreviewQuestionTemplateHandler;
use App\QuestionCatalog\Application\Query\PreviewQuestionTemplateQuery;
use App\QuestionCatalog\Application\Query\QuestionFinderInterface;
use App\QuestionCatalog\Application\Query\QuestionThemeFinderInterface;
use App\QuestionCatalog\Application\Query\TemplatePreviewFinderInterface;
use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Exception\InvalidDisplayOrderException;
use App\QuestionCatalog\Domain\Exception\InvalidQuestionIdException;
use App\QuestionCatalog\Domain\Exception\InvalidTemplateProfileException;
use App\QuestionCatalog\Domain\Exception\InvalidThemeIdException;
use App\QuestionCatalog\Domain\Exception\QuestionNotFoundException;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNameAlreadyExistsException;
use App\QuestionCatalog\Domain\Exception\QuestionThemeNotFoundException;
use App\QuestionCatalog\Domain\Repository\QuestionRepository;
use App\QuestionCatalog\Domain\Repository\QuestionThemeRepository;
use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\Security\LeadAccessPermissionStrategy;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class QuestionCatalogHandlersTest extends TestCase
{
    public function testThemeHandlersFullLifecycleAndErrorCases(): void
    {
        /** @var array<string, QuestionTheme> $themes */
        $themes = [];
        $themeRepository = $this->createInMemoryThemeRepository($themes);
        $themeFinder = $this->createInMemoryThemeFinder($themes);
        $guard = $this->createAuthorizationGuard();
        $clock = new MockClock('2026-02-01T10:00:00+00:00');

        $createHandler = new CreateQuestionThemeHandler($guard, $themeRepository, $clock);
        $renameHandler = new RenameQuestionThemeHandler($guard, $themeRepository, $clock);
        $hideHandler = new HideQuestionThemeHandler($guard, $themeRepository, $clock);
        $showHandler = new ShowQuestionThemeHandler($guard, $themeRepository, $clock);
        $listHandler = new ListQuestionThemesHandler($guard, $themeFinder);
        $getHandler = new GetQuestionThemeHandler($guard, $themeFinder);

        $lead = $this->makeLeadSubject(
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Create),
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Read),
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Update),
        );

        $theme1Id = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01';
        $theme2Id = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02';
        $missingId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';

        // Create two themes
        $createHandler(new CreateQuestionThemeCommand($lead, $theme1Id, 'Architecture Backend', 1));
        $createHandler(new CreateQuestionThemeCommand($lead, $theme2Id, 'Frontend Core', 2));

        self::assertCount(2, $listHandler(new ListQuestionThemesQuery($lead)));

        $fetched = $getHandler(new GetQuestionThemeQuery($lead, $theme1Id));
        self::assertSame('Architecture Backend', $fetched->name);
        self::assertSame('VISIBLE', $fetched->status);
        self::assertSame(1, $fetched->displayOrder);

        // Duplicate name (case/whitespace insensitive) fails on create
        try {
            $createHandler(new CreateQuestionThemeCommand($lead, ThemeId::generate()->toString(), '  architecture   backend ', 3));
            self::fail('Expected QuestionThemeNameAlreadyExistsException.');
        } catch (QuestionThemeNameAlreadyExistsException) {
            // Expected
        }

        // Rename theme1 keeping its own normalized name (with different case/order) succeeds
        $clock->modify('+1 hour');
        $renameHandler(new RenameQuestionThemeCommand($lead, $theme1Id, 'ARCHITECTURE BACKEND', 5));
        $renamed = $getHandler(new GetQuestionThemeQuery($lead, $theme1Id));
        self::assertSame('ARCHITECTURE BACKEND', $renamed->name);
        self::assertSame(5, $renamed->displayOrder);

        // Rename theme1 to theme2's normalized name fails with 409 exception
        try {
            $renameHandler(new RenameQuestionThemeCommand($lead, $theme1Id, '  frontend   core ', 5));
            self::fail('Expected QuestionThemeNameAlreadyExistsException.');
        } catch (QuestionThemeNameAlreadyExistsException) {
            // Expected
        }

        // Hide & filter by status
        $hideHandler(new HideQuestionThemeCommand($lead, $theme1Id));
        self::assertSame('HIDDEN', $getHandler(new GetQuestionThemeQuery($lead, $theme1Id))->status);
        self::assertCount(1, $listHandler(new ListQuestionThemesQuery($lead, ThemeStatus::HIDDEN)));
        self::assertCount(1, $listHandler(new ListQuestionThemesQuery($lead, ThemeStatus::VISIBLE)));

        // Show again
        $showHandler(new ShowQuestionThemeCommand($lead, $theme1Id));
        self::assertSame('VISIBLE', $getHandler(new GetQuestionThemeQuery($lead, $theme1Id))->status);
        self::assertCount(0, $listHandler(new ListQuestionThemesQuery($lead, ThemeStatus::HIDDEN)));

        // Not found cases across all theme handlers
        foreach ([
            static fn () => $getHandler(new GetQuestionThemeQuery($lead, $missingId)),
            static fn () => $renameHandler(new RenameQuestionThemeCommand($lead, $missingId, 'Ghost', 0)),
            static fn () => $hideHandler(new HideQuestionThemeCommand($lead, $missingId)),
            static fn () => $showHandler(new ShowQuestionThemeCommand($lead, $missingId)),
        ] as $call) {
            try {
                $call();
                self::fail('Expected QuestionThemeNotFoundException.');
            } catch (QuestionThemeNotFoundException) {
                // Expected
            }
        }

        // Invalid UUID on get
        try {
            $getHandler(new GetQuestionThemeQuery($lead, 'not-a-uuid'));
            self::fail('Expected InvalidThemeIdException.');
        } catch (InvalidThemeIdException) {
            // Expected
        }

        // Negative display order on create
        $this->expectException(InvalidDisplayOrderException::class);
        $createHandler(new CreateQuestionThemeCommand($lead, ThemeId::generate()->toString(), 'Negative', -1));
    }

    public function testQuestionHandlersFullLifecycleAndErrorCases(): void
    {
        /** @var array<string, QuestionTheme> $themes */
        $themes = [];
        /** @var array<string, Question> $questions */
        $questions = [];

        $themeRepository = $this->createInMemoryThemeRepository($themes);
        $questionRepository = $this->createInMemoryQuestionRepository($questions);
        $questionFinder = $this->createInMemoryQuestionFinder($questions);
        $guard = $this->createAuthorizationGuard();
        $clock = new MockClock('2026-02-01T10:00:00+00:00');

        $createThemeHandler = new CreateQuestionThemeHandler($guard, $themeRepository, $clock);
        $createQuestionHandler = new CreateQuestionHandler($guard, $themeRepository, $questionRepository, $clock);
        $updateQuestionHandler = new UpdateQuestionHandler($guard, $questionRepository, $themeRepository, $clock);
        $deactivateHandler = new DeactivateQuestionHandler($guard, $questionRepository, $clock);
        $activateHandler = new ActivateQuestionHandler($guard, $questionRepository, $clock);
        $getQuestionHandler = new GetQuestionHandler($guard, $questionFinder);

        $lead = $this->makeLeadSubject(
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Create),
            new Permission(QuestionCatalogPermissionNode::Question, Action::Create),
            new Permission(QuestionCatalogPermissionNode::Question, Action::Read),
            new Permission(QuestionCatalogPermissionNode::Question, Action::Update),
        );

        $theme1Id = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01';
        $theme2Id = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02';
        $questionId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11';
        $missingId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';

        $createThemeHandler(new CreateQuestionThemeCommand($lead, $theme1Id, 'Backend', 1));
        $createThemeHandler(new CreateQuestionThemeCommand($lead, $theme2Id, 'Frontend', 2));

        // Create question
        $createQuestionHandler(new CreateQuestionCommand(
            actor: $lead,
            id: $questionId,
            themeId: $theme1Id,
            label: 'Explain database indexing',
            roleTarget: RoleTarget::BACK,
            required: true,
            displayOrder: 10,
        ));

        $view = $getQuestionHandler(new GetQuestionQuery($lead, $questionId));
        self::assertSame($questionId, $view->id);
        self::assertSame($theme1Id, $view->themeId);
        self::assertSame('Backend', $view->themeName);
        self::assertSame('Explain database indexing', $view->label);
        self::assertSame('BACK', $view->roleTarget);
        self::assertTrue($view->required);
        self::assertSame(10, $view->displayOrder);
        self::assertSame('ACTIVE', $view->status);

        // Update question (including moving to theme2)
        $clock->modify('+30 minutes');
        $updateQuestionHandler(new UpdateQuestionCommand(
            actor: $lead,
            id: $questionId,
            themeId: $theme2Id,
            label: 'Explain browser rendering pipeline',
            roleTarget: RoleTarget::FRONT,
            required: false,
            displayOrder: 2,
        ));

        $updated = $getQuestionHandler(new GetQuestionQuery($lead, $questionId));
        self::assertSame($theme2Id, $updated->themeId);
        self::assertSame('Frontend', $updated->themeName);
        self::assertSame('Explain browser rendering pipeline', $updated->label);
        self::assertSame('FRONT', $updated->roleTarget);
        self::assertFalse($updated->required);
        self::assertSame(2, $updated->displayOrder);

        // Deactivate & activate
        $deactivateHandler(new DeactivateQuestionCommand($lead, $questionId));
        self::assertSame('INACTIVE', $getQuestionHandler(new GetQuestionQuery($lead, $questionId))->status);

        $activateHandler(new ActivateQuestionCommand($lead, $questionId));
        self::assertSame('ACTIVE', $getQuestionHandler(new GetQuestionQuery($lead, $questionId))->status);

        // Create with missing theme -> QuestionThemeNotFoundException
        try {
            $createQuestionHandler(new CreateQuestionCommand($lead, QuestionId::generate()->toString(), $missingId, 'Orphan', RoleTarget::ALL, false, 0));
            self::fail('Expected QuestionThemeNotFoundException.');
        } catch (QuestionThemeNotFoundException) {
            // Expected
        }

        // Update with missing target theme -> QuestionThemeNotFoundException
        try {
            $updateQuestionHandler(new UpdateQuestionCommand($lead, $questionId, $missingId, 'Orphan', RoleTarget::ALL, false, 0));
            self::fail('Expected QuestionThemeNotFoundException.');
        } catch (QuestionThemeNotFoundException) {
            // Expected
        }

        // Missing question across get, update, activate, deactivate
        foreach ([
            static fn () => $getQuestionHandler(new GetQuestionQuery($lead, $missingId)),
            static fn () => $updateQuestionHandler(new UpdateQuestionCommand($lead, $missingId, $theme1Id, 'X', RoleTarget::ALL, false, 0)),
            static fn () => $activateHandler(new ActivateQuestionCommand($lead, $missingId)),
            static fn () => $deactivateHandler(new DeactivateQuestionCommand($lead, $missingId)),
        ] as $call) {
            try {
                $call();
                self::fail('Expected QuestionNotFoundException.');
            } catch (QuestionNotFoundException) {
                // Expected
            }
        }

        // Invalid question UUID
        $this->expectException(InvalidQuestionIdException::class);
        $getQuestionHandler(new GetQuestionQuery($lead, 'invalid-uuid'));
    }

    public function testPreviewQuestionTemplateHandlerBuildsImmutableSnapshotAndValidatesProfile(): void
    {
        $guard = $this->createAuthorizationGuard();
        $clock = new MockClock('2026-03-01T14:30:00+02:00');

        /** @var list<TemplateQuestionSnapshot> $sourceSnapshots */
        $sourceSnapshots = [
            new TemplateQuestionSnapshot(
                questionId: QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11'),
                themeId: ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
                themeName: 'Architecture',
                themeDisplayOrder: 1,
                label: 'Explain hexagonal architecture',
                roleTarget: RoleTarget::BACK,
                required: true,
                displayOrder: 1,
            ),
            new TemplateQuestionSnapshot(
                questionId: QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12'),
                themeId: ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
                themeName: 'Architecture',
                themeDisplayOrder: 1,
                label: 'Describe your testing strategy',
                roleTarget: RoleTarget::ALL,
                required: false,
                displayOrder: 2,
            ),
        ];

        $capturedProfile = null;
        $previewFinder = new class($sourceSnapshots, $capturedProfile) implements TemplatePreviewFinderInterface {
            /**
             * @param list<TemplateQuestionSnapshot> $snapshots
             */
            public function __construct(
                private array &$snapshots,
                private ?TemplateProfile &$capturedProfile,
            ) {
            }

            public function findActiveQuestionsForProfile(TemplateProfile $profile): array
            {
                $this->capturedProfile = $profile;

                return $this->snapshots;
            }
        };

        $handler = new PreviewQuestionTemplateHandler($guard, $previewFinder, $clock);
        $lead = $this->makeLeadSubject(
            new Permission(QuestionCatalogPermissionNode::QuestionTemplate, Action::Read),
        );

        $response = $handler(new PreviewQuestionTemplateQuery($lead, 'BACK'));

        // Mutate underlying source after preview capture to prove response immutability
        $sourceSnapshots = [];

        self::assertSame(TemplateProfile::BACK, $capturedProfile);
        self::assertSame('BACK', $response->profile);
        self::assertSame('2026-03-01T12:30:00+00:00', $response->capturedAt);
        self::assertSame(2, $response->totalQuestions);
        self::assertCount(2, $response->questions);
        self::assertSame('Explain hexagonal architecture', $response->questions[0]->label);
        self::assertSame('BACK', $response->questions[0]->roleTarget);
        self::assertTrue($response->questions[0]->required);
        self::assertSame('ALL', $response->questions[1]->roleTarget);
        self::assertFalse($response->questions[1]->required);

        // Invalid profile fails closed
        $this->expectException(InvalidTemplateProfileException::class);
        $handler(new PreviewQuestionTemplateQuery($lead, 'ALL'));
    }

    #[DataProvider('provideUnauthorizedSubjects')]
    public function testAllHandlersEnforceAuthorizationGuardFailClosed(AuthenticatedSubject $unauthorizedActor): void
    {
        /** @var array<string, QuestionTheme> $themes */
        $themes = [];
        /** @var array<string, Question> $questions */
        $questions = [];
        $themeRepo = $this->createInMemoryThemeRepository($themes);
        $questionRepo = $this->createInMemoryQuestionRepository($questions);
        $themeFinder = $this->createInMemoryThemeFinder($themes);
        $questionFinder = $this->createInMemoryQuestionFinder($questions);
        $previewFinder = new class implements TemplatePreviewFinderInterface {
            public function findActiveQuestionsForProfile(TemplateProfile $profile): array
            {
                return [];
            }
        };
        $guard = $this->createAuthorizationGuard();
        $clock = new MockClock('2026-02-01T10:00:00+00:00');

        $id = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01';

        $invocations = [
            static fn () => (new CreateQuestionThemeHandler($guard, $themeRepo, $clock))(new CreateQuestionThemeCommand($unauthorizedActor, $id, 'Name', 0)),
            static fn () => (new RenameQuestionThemeHandler($guard, $themeRepo, $clock))(new RenameQuestionThemeCommand($unauthorizedActor, $id, 'Name', 0)),
            static fn () => (new HideQuestionThemeHandler($guard, $themeRepo, $clock))(new HideQuestionThemeCommand($unauthorizedActor, $id)),
            static fn () => (new ShowQuestionThemeHandler($guard, $themeRepo, $clock))(new ShowQuestionThemeCommand($unauthorizedActor, $id)),
            static fn () => (new CreateQuestionHandler($guard, $themeRepo, $questionRepo, $clock))(new CreateQuestionCommand($unauthorizedActor, $id, $id, 'Label', RoleTarget::ALL, false, 0)),
            static fn () => (new UpdateQuestionHandler($guard, $questionRepo, $themeRepo, $clock))(new UpdateQuestionCommand($unauthorizedActor, $id, $id, 'Label', RoleTarget::ALL, false, 0)),
            static fn () => (new ActivateQuestionHandler($guard, $questionRepo, $clock))(new ActivateQuestionCommand($unauthorizedActor, $id)),
            static fn () => (new DeactivateQuestionHandler($guard, $questionRepo, $clock))(new DeactivateQuestionCommand($unauthorizedActor, $id)),
            static fn () => (new ListQuestionThemesHandler($guard, $themeFinder))(new ListQuestionThemesQuery($unauthorizedActor)),
            static fn () => (new GetQuestionThemeHandler($guard, $themeFinder))(new GetQuestionThemeQuery($unauthorizedActor, $id)),
            static fn () => (new GetQuestionHandler($guard, $questionFinder))(new GetQuestionQuery($unauthorizedActor, $id)),
            static fn () => (new PreviewQuestionTemplateHandler($guard, $previewFinder, $clock))(new PreviewQuestionTemplateQuery($unauthorizedActor, 'BACK')),
        ];

        foreach ($invocations as $invoke) {
            try {
                $invoke();
                self::fail('Expected AccessDeniedException.');
            } catch (AccessDeniedException $exception) {
                self::assertFalse($exception->decision->granted);
            }
        }
    }

    /**
     * @return iterable<string, array{AuthenticatedSubject}>
     */
    public static function provideUnauthorizedSubjects(): iterable
    {
        $allPermissions = new PermissionSet(
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Create),
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Read),
            new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Update),
            new Permission(QuestionCatalogPermissionNode::Question, Action::Create),
            new Permission(QuestionCatalogPermissionNode::Question, Action::Read),
            new Permission(QuestionCatalogPermissionNode::Question, Action::Update),
            new Permission(QuestionCatalogPermissionNode::QuestionTemplate, Action::Read),
        );

        yield 'LEAD without RBAC permissions' => [
            new AuthenticatedSubject(
                identifier: 'lead@example.com',
                permissions: PermissionSet::empty(),
                scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
            ),
        ];

        yield 'COLLABORATOR with all RBAC permissions' => [
            new AuthenticatedSubject(
                identifier: 'collab@example.com',
                permissions: $allPermissions,
                scopes: new SecurityScopes(new ActorRoleScope(ActorRole::COLLABORATOR)),
            ),
        ];

        yield 'CTO with all RBAC permissions' => [
            new AuthenticatedSubject(
                identifier: 'cto@example.com',
                permissions: $allPermissions,
                scopes: new SecurityScopes(new ActorRoleScope(ActorRole::CTO)),
            ),
        ];

        yield 'missing ActorRoleScope with all RBAC permissions' => [
            new AuthenticatedSubject(
                identifier: 'noscope@example.com',
                permissions: $allPermissions,
                scopes: SecurityScopes::empty(),
            ),
        ];
    }

    private function createAuthorizationGuard(): AuthorizationGuard
    {
        return new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new LeadAccessPermissionStrategy(),
        ]));
    }

    private function makeLeadSubject(Permission ...$permissions): AuthenticatedSubject
    {
        return new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet(...$permissions),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );
    }

    /**
     * @param array<string, QuestionTheme> $themes
     */
    private function createInMemoryThemeRepository(array &$themes): QuestionThemeRepository
    {
        return new class($themes) implements QuestionThemeRepository {
            /**
             * @param array<string, QuestionTheme> $themes
             */
            public function __construct(private array &$themes)
            {
            }

            public function save(QuestionTheme $theme): void
            {
                $this->themes[$theme->id()->toString()] = $theme;
            }

            public function findById(ThemeId $id): ?QuestionTheme
            {
                return $this->themes[$id->toString()] ?? null;
            }

            public function existsByNormalizedName(string $normalizedName): bool
            {
                foreach ($this->themes as $theme) {
                    if ($theme->normalizedName() === $normalizedName) {
                        return true;
                    }
                }

                return false;
            }

            public function existsByNormalizedNameExcludingId(string $normalizedName, ThemeId $excludedId): bool
            {
                foreach ($this->themes as $theme) {
                    if ($theme->normalizedName() === $normalizedName && !$theme->id()->equals($excludedId)) {
                        return true;
                    }
                }

                return false;
            }
        };
    }

    /**
     * @param array<string, QuestionTheme> $themes
     */
    private function createInMemoryThemeFinder(array &$themes): QuestionThemeFinderInterface
    {
        return new class($themes) implements QuestionThemeFinderInterface {
            /**
             * @param array<string, QuestionTheme> $themes
             */
            public function __construct(private array &$themes)
            {
            }

            public function findById(ThemeId $id): ?QuestionThemeView
            {
                $theme = $this->themes[$id->toString()] ?? null;

                return null !== $theme ? self::toView($theme) : null;
            }

            public function findAll(?ThemeStatus $status = null): array
            {
                $views = [];
                foreach ($this->themes as $theme) {
                    if (null !== $status && $theme->status() !== $status) {
                        continue;
                    }

                    $views[] = self::toView($theme);
                }

                return $views;
            }

            private static function toView(QuestionTheme $theme): QuestionThemeView
            {
                return new QuestionThemeView(
                    id: $theme->id()->toString(),
                    name: $theme->name()->toString(),
                    status: $theme->status()->value,
                    displayOrder: $theme->displayOrder()->toInt(),
                    createdAt: $theme->createdAt()->format(\DateTimeInterface::ATOM),
                    updatedAt: $theme->updatedAt()->format(\DateTimeInterface::ATOM),
                );
            }
        };
    }

    /**
     * @param array<string, Question> $questions
     */
    private function createInMemoryQuestionRepository(array &$questions): QuestionRepository
    {
        return new class($questions) implements QuestionRepository {
            /**
             * @param array<string, Question> $questions
             */
            public function __construct(private array &$questions)
            {
            }

            public function save(Question $question): void
            {
                $this->questions[$question->id()->toString()] = $question;
            }

            public function findById(QuestionId $id): ?Question
            {
                return $this->questions[$id->toString()] ?? null;
            }
        };
    }

    /**
     * @param array<string, Question> $questions
     */
    private function createInMemoryQuestionFinder(array &$questions): QuestionFinderInterface
    {
        return new class($questions) implements QuestionFinderInterface {
            /**
             * @param array<string, Question> $questions
             */
            public function __construct(private array &$questions)
            {
            }

            public function findById(QuestionId $id): ?QuestionView
            {
                $question = $this->questions[$id->toString()] ?? null;
                if (null === $question) {
                    return null;
                }

                return new QuestionView(
                    id: $question->id()->toString(),
                    themeId: $question->themeId()->toString(),
                    themeName: $question->theme()->name()->toString(),
                    label: $question->label()->toString(),
                    roleTarget: $question->roleTarget()->value,
                    required: $question->isRequired(),
                    displayOrder: $question->displayOrder()->toInt(),
                    status: $question->status()->value,
                    createdAt: $question->createdAt()->format(\DateTimeInterface::ATOM),
                    updatedAt: $question->updatedAt()->format(\DateTimeInterface::ATOM),
                );
            }
        };
    }
}
