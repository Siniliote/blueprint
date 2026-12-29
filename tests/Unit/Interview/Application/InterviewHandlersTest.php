<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Application;

use App\Interview\Application\Command\CreateCollaboratorCommand;
use App\Interview\Application\Command\CreateCollaboratorHandler;
use App\Interview\Application\Command\OpenInterviewCommand;
use App\Interview\Application\Command\OpenInterviewHandler;
use App\Interview\Application\DTO\CollaboratorView;
use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Interview\Application\DTO\InterviewLeadView;
use App\Interview\Application\Query\CollaboratorFinderInterface;
use App\Interview\Application\Query\GetCollaboratorHandler;
use App\Interview\Application\Query\GetCollaboratorQuery;
use App\Interview\Application\Query\GetInterviewHandler;
use App\Interview\Application\Query\GetInterviewQuery;
use App\Interview\Application\Query\InterviewLeadFinderInterface;
use App\Interview\Application\Query\ListCollaboratorsHandler;
use App\Interview\Application\Query\ListCollaboratorsQuery;
use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Exception\CollaboratorNameAlreadyExistsException;
use App\Interview\Domain\Exception\CollaboratorNotFoundException;
use App\Interview\Domain\Exception\InterviewAlreadyExistsForPeriodException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Repository\CollaboratorRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewLeadPermissionStrategy;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Shared\Application\QuestionTemplate\ActiveQuestionTemplateProviderInterface;
use App\Shared\Application\QuestionTemplate\ActiveTemplateProfile;
use App\Shared\Application\QuestionTemplate\FrozenRoleTemplate;
use App\Shared\Application\QuestionTemplate\FrozenTemplateQuestion;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class InterviewHandlersTest extends TestCase
{
    public function testCreateCollaboratorHandlerPersistsAndRejectsDuplicatesAndUnauthorized(): void
    {
        $saved = null;
        $exists = false;
        $repo = new class($saved, $exists) implements CollaboratorRepository {
            public function __construct(
                private ?Collaborator &$saved,
                private bool &$exists,
            ) {
            }

            public function save(Collaborator $collaborator): void
            {
                $this->saved = $collaborator;
            }

            public function findById(CollaboratorId $id): ?Collaborator
            {
                return null;
            }

            public function existsByNormalizedName(string $normalizedName): bool
            {
                return $this->exists;
            }
        };

        $clock = new MockClock('2026-03-01T10:00:00+00:00');
        $handler = new CreateCollaboratorHandler($this->createGuard(), $repo, $clock);
        $lead = $this->makeLeadSubject(
            new Permission(InterviewPermissionNode::Collaborator, Action::Create),
        );
        $id = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01';

        $handler(new CreateCollaboratorCommand($lead, $id, '  Alice   Martin ', 'BACK'));

        self::assertInstanceOf(Collaborator::class, $saved);
        self::assertSame($id, $saved->id()->toString());
        self::assertSame('Alice   Martin', $saved->displayName()->toString());
        self::assertSame('alice martin', $saved->normalizedName());
        self::assertSame(CollaboratorProfile::BACK, $saved->profile());
        self::assertSame($clock->now()->getTimestamp(), $saved->createdAt()->getTimestamp());

        // Duplicate normalized name -> CollaboratorNameAlreadyExistsException
        $exists = true;
        try {
            $handler(new CreateCollaboratorCommand($lead, $id, 'ALICE MARTIN', 'FRONT'));
            self::fail('Expected CollaboratorNameAlreadyExistsException.');
        } catch (CollaboratorNameAlreadyExistsException) {
            // Expected
        }

        // Unauthorized actor -> AccessDeniedException
        $this->expectException(AccessDeniedException::class);
        $handler(new CreateCollaboratorCommand(
            $this->makeNonLeadSubject(ActorRole::COLLABORATOR, new Permission(InterviewPermissionNode::Collaborator, Action::Create)),
            $id,
            'Bob',
            'FRONT',
        ));
    }

    public function testOpenInterviewHandlerCapturesTemplateForCollaboratorProfileAndFreezesEntries(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $backCollab = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            CollaboratorName::fromString('Alice Back'),
            CollaboratorProfile::BACK,
            $now,
        );
        $frontCollab = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02'),
            CollaboratorName::fromString('Bob Front'),
            CollaboratorProfile::FRONT,
            $now,
        );

        $collaboratorRepo = new class([$backCollab->id()->toString() => $backCollab, $frontCollab->id()->toString() => $frontCollab]) implements CollaboratorRepository {
            /** @param array<string, Collaborator> $items */
            public function __construct(private readonly array $items)
            {
            }

            public function save(Collaborator $collaborator): void
            {
            }

            public function findById(CollaboratorId $id): ?Collaborator
            {
                return $this->items[$id->toString()] ?? null;
            }

            public function existsByNormalizedName(string $normalizedName): bool
            {
                return false;
            }
        };

        /** @var list<Interview> $savedInterviews */
        $savedInterviews = [];
        $existsForPeriod = false;
        $interviewRepo = new class($savedInterviews, $existsForPeriod) implements InterviewRepository {
            /** @param list<Interview> $savedInterviews */
            public function __construct(
                private array &$savedInterviews,
                private bool &$existsForPeriod,
            ) {
            }

            public function save(Interview $interview): void
            {
                $this->savedInterviews[] = $interview;
            }

            public function findById(InterviewId $id): ?Interview
            {
                return null;
            }

            public function existsByCollaboratorAndNormalizedPeriod(CollaboratorId $collaboratorId, string $normalizedPeriod): bool
            {
                return $this->existsForPeriod;
            }
        };

        /** @var list<ActiveTemplateProfile> $requestedProfiles */
        $requestedProfiles = [];
        $capturedAt = new \DateTimeImmutable('2026-03-01T09:55:00+00:00');
        $templateProvider = new class($requestedProfiles, $capturedAt) implements ActiveQuestionTemplateProviderInterface {
            /** @param list<ActiveTemplateProfile> $requestedProfiles */
            public function __construct(
                private array &$requestedProfiles,
                private readonly \DateTimeImmutable $capturedAt,
            ) {
            }

            public function captureForProfile(ActiveTemplateProfile $profile): FrozenRoleTemplate
            {
                $this->requestedProfiles[] = $profile;

                return new FrozenRoleTemplate(
                    profile: $profile,
                    capturedAt: $this->capturedAt,
                    questions: [
                        new FrozenTemplateQuestion(
                            questionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c11',
                            themeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c01',
                            themeName: 'Architecture',
                            themeDisplayOrder: 1,
                            label: 'Question for '.$profile->value,
                            roleTarget: $profile->value,
                            required: true,
                            displayOrder: 1,
                        ),
                    ],
                );
            }
        };

        $idGenerator = new class implements InterviewIdGenerator {
            public function nextCollaboratorId(): CollaboratorId
            {
                return CollaboratorId::generate();
            }

            public function nextInterviewId(): InterviewId
            {
                return InterviewId::generate();
            }

            public function nextQuestionEntryId(): InterviewQuestionEntryId
            {
                return InterviewQuestionEntryId::generate();
            }

            public function nextAccessId(): InterviewAccessId
            {
                return InterviewAccessId::generate();
            }

            public function nextAccessEventId(): InterviewAccessEventId
            {
                return InterviewAccessEventId::generate();
            }

            public function nextAccessSessionId(): InterviewAccessSessionId
            {
                return InterviewAccessSessionId::generate();
            }
        };

        $clock = new MockClock('2026-03-01T10:00:00+00:00');
        $handler = new OpenInterviewHandler(
            $this->createGuard(),
            $collaboratorRepo,
            $interviewRepo,
            $templateProvider,
            $idGenerator,
            $clock,
        );
        $lead = $this->makeLeadSubject(
            new Permission(InterviewPermissionNode::Interview, Action::Create),
        );

        // Open for BACK and FRONT collaborators
        $handler(new OpenInterviewCommand($lead, InterviewId::generate()->toString(), $backCollab->id()->toString(), 'S1 2026'));
        $handler(new OpenInterviewCommand($lead, InterviewId::generate()->toString(), $frontCollab->id()->toString(), 'S1 2026'));

        self::assertSame([ActiveTemplateProfile::BACK, ActiveTemplateProfile::FRONT], $requestedProfiles);
        self::assertCount(2, $savedInterviews);
        self::assertSame('Question for BACK', $savedInterviews[0]->entries()[0]->questionLabel());
        self::assertSame('Question for FRONT', $savedInterviews[1]->entries()[0]->questionLabel());
        self::assertSame($capturedAt, $savedInterviews[0]->templateCapturedAt());

        // Unknown collaborator -> CollaboratorNotFoundException
        try {
            $handler(new OpenInterviewCommand($lead, InterviewId::generate()->toString(), CollaboratorId::generate()->toString(), 'S1 2026'));
            self::fail('Expected CollaboratorNotFoundException.');
        } catch (CollaboratorNotFoundException) {
            // Expected
        }

        // Duplicate period -> InterviewAlreadyExistsForPeriodException
        $existsForPeriod = true;
        try {
            $handler(new OpenInterviewCommand($lead, InterviewId::generate()->toString(), $backCollab->id()->toString(), '  s1  2026 '));
            self::fail('Expected InterviewAlreadyExistsForPeriodException.');
        } catch (InterviewAlreadyExistsForPeriodException) {
            // Expected
        }

        // Unauthorized -> AccessDeniedException
        $this->expectException(AccessDeniedException::class);
        $handler(new OpenInterviewCommand(
            $this->makeNonLeadSubject(ActorRole::CTO, new Permission(InterviewPermissionNode::Interview, Action::Create)),
            InterviewId::generate()->toString(),
            $backCollab->id()->toString(),
            'S2 2026',
        ));
    }

    public function testReadHandlersEnforceAuthorizationAndReturnViewsOrThrowNotFound(): void
    {
        $collabId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01';
        $collabView = new CollaboratorView(
            id: $collabId,
            displayName: 'Alice Martin',
            profile: 'BACK',
            active: true,
            createdAt: '2026-03-01T10:00:00+00:00',
            updatedAt: '2026-03-01T10:00:00+00:00',
        );

        $capturedActiveFilter = null;
        $collaboratorFinder = new class($collabView, $capturedActiveFilter) implements CollaboratorFinderInterface {
            public function __construct(
                private readonly CollaboratorView $view,
                private ?bool &$capturedActiveFilter,
            ) {
            }

            public function findById(CollaboratorId $id): ?CollaboratorView
            {
                return $id->toString() === $this->view->id ? $this->view : null;
            }

            public function findAll(?bool $active = null): array
            {
                $this->capturedActiveFilter = $active;

                return [$this->view];
            }
        };

        $interviewId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b10';
        $interviewView = new InterviewLeadView(
            id: $interviewId,
            collaboratorId: $collabId,
            collaboratorName: 'Alice Martin',
            collaboratorProfile: 'BACK',
            period: 'S1 2026',
            status: 'PREPARATION',
            templateCapturedAt: '2026-03-01T10:00:00+00:00',
            lastCollaboratorAccessedAt: null,
            access: new InterviewAccessSummaryView('INACTIVE', null, null, null),
            questions: [],
            createdAt: '2026-03-01T10:00:00+00:00',
            updatedAt: '2026-03-01T10:00:00+00:00',
        );
        $interviewFinder = new class($interviewView) implements InterviewLeadFinderInterface {
            public function __construct(private readonly InterviewLeadView $view)
            {
            }

            public function findById(InterviewId $id): ?InterviewLeadView
            {
                return $id->toString() === $this->view->id ? $this->view : null;
            }
        };

        $guard = $this->createGuard();
        $lead = $this->makeLeadSubject(
            new Permission(InterviewPermissionNode::Collaborator, Action::Read),
            new Permission(InterviewPermissionNode::Interview, Action::Read),
        );

        $getCollaborator = new GetCollaboratorHandler($guard, $collaboratorFinder);
        self::assertSame($collabView, $getCollaborator(new GetCollaboratorQuery($lead, $collabId)));

        try {
            $getCollaborator(new GetCollaboratorQuery($lead, CollaboratorId::generate()->toString()));
            self::fail('Expected CollaboratorNotFoundException.');
        } catch (CollaboratorNotFoundException) {
            // Expected
        }

        $listCollaborators = new ListCollaboratorsHandler($guard, $collaboratorFinder);
        self::assertSame([$collabView], $listCollaborators(new ListCollaboratorsQuery($lead, true)));
        self::assertTrue($capturedActiveFilter);

        $getInterview = new GetInterviewHandler($guard, $interviewFinder);
        self::assertSame($interviewView, $getInterview(new GetInterviewQuery($lead, $interviewId)));

        try {
            $getInterview(new GetInterviewQuery($lead, InterviewId::generate()->toString()));
            self::fail('Expected InterviewNotFoundException.');
        } catch (InterviewNotFoundException) {
            // Expected
        }

        $this->expectException(AccessDeniedException::class);
        $getInterview(new GetInterviewQuery(
            $this->makeNonLeadSubject(ActorRole::COLLABORATOR, new Permission(InterviewPermissionNode::Interview, Action::Read)),
            $interviewId,
        ));
    }

    private function createGuard(): AuthorizationGuard
    {
        return new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new InterviewLeadPermissionStrategy(),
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

    private function makeNonLeadSubject(ActorRole $role, Permission ...$permissions): AuthenticatedSubject
    {
        return new AuthenticatedSubject(
            identifier: 'actor@example.com',
            permissions: new PermissionSet(...$permissions),
            scopes: new SecurityScopes(new ActorRoleScope($role)),
        );
    }
}
