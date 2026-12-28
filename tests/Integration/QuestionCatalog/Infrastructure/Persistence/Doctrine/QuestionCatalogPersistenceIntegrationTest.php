<?php

declare(strict_types=1);

namespace App\Tests\Integration\QuestionCatalog\Infrastructure\Persistence\Doctrine;

use App\QuestionCatalog\Application\Command\CreateQuestionCommand;
use App\QuestionCatalog\Application\Command\CreateQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\DeactivateQuestionCommand;
use App\QuestionCatalog\Application\Command\HideQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\RenameQuestionThemeCommand;
use App\QuestionCatalog\Application\Command\UpdateQuestionCommand;
use App\QuestionCatalog\Application\Listing\QuestionThemeSummaryDataLoaderInterface;
use App\QuestionCatalog\Application\Query\QuestionFinderInterface;
use App\QuestionCatalog\Application\Query\QuestionThemeFinderInterface;
use App\QuestionCatalog\Application\Query\TemplatePreviewFinderInterface;
use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Event\QuestionStatusWasChanged;
use App\QuestionCatalog\Domain\Event\QuestionThemeVisibilityWasChanged;
use App\QuestionCatalog\Domain\Event\QuestionThemeWasCreated;
use App\QuestionCatalog\Domain\Event\QuestionThemeWasRenamed;
use App\QuestionCatalog\Domain\Event\QuestionWasCreated;
use App\QuestionCatalog\Domain\Event\QuestionWasUpdated;
use App\QuestionCatalog\Domain\Repository\QuestionRepository;
use App\QuestionCatalog\Domain\Repository\QuestionThemeRepository;
use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class QuestionCatalogPersistenceIntegrationTest extends KernelTestCase
{
    public function testRepositoriesPersistRoundTripCustomTypesAndNormalizedUniqueness(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $themeRepository = $container->get(QuestionThemeRepository::class);
        $questionRepository = $container->get(QuestionRepository::class);

        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');
        $theme1Id = ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a01');
        $theme2Id = ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a02');
        $questionId = QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4a11');

        $theme1 = QuestionTheme::create($theme1Id, ThemeName::fromString('Architecture Backend'), DisplayOrder::fromInt(1), $now);
        $theme2 = QuestionTheme::create($theme2Id, ThemeName::fromString('Frontend Core'), DisplayOrder::fromInt(2), $now);
        $question = Question::create(
            $questionId,
            $theme1,
            QuestionLabel::fromString('Explain idempotency in HTTP APIs'),
            RoleTarget::BACK,
            true,
            DisplayOrder::fromInt(5),
            $now,
        );

        $themeRepository->save($theme1);
        $themeRepository->save($theme2);
        $questionRepository->save($question);
        $em->flush();
        $em->clear();

        // Reload via repositories (custom DBAL types round-trip)
        $loadedTheme = $themeRepository->findById($theme1Id);
        self::assertNotNull($loadedTheme);
        self::assertTrue($theme1Id->equals($loadedTheme->id()));
        self::assertSame('Architecture Backend', $loadedTheme->name()->toString());
        self::assertSame('architecture backend', $loadedTheme->normalizedName());
        self::assertSame(ThemeStatus::VISIBLE, $loadedTheme->status());
        self::assertSame(1, $loadedTheme->displayOrder()->toInt());

        $loadedQuestion = $questionRepository->findById($questionId);
        self::assertNotNull($loadedQuestion);
        self::assertTrue($questionId->equals($loadedQuestion->id()));
        self::assertTrue($theme1Id->equals($loadedQuestion->themeId()));
        self::assertSame('Explain idempotency in HTTP APIs', $loadedQuestion->label()->toString());
        self::assertSame(RoleTarget::BACK, $loadedQuestion->roleTarget());
        self::assertTrue($loadedQuestion->isRequired());
        self::assertSame(5, $loadedQuestion->displayOrder()->toInt());
        self::assertSame(QuestionStatus::ACTIVE, $loadedQuestion->status());

        // Normalized uniqueness queries
        self::assertTrue($themeRepository->existsByNormalizedName('architecture backend'));
        self::assertFalse($themeRepository->existsByNormalizedName('nonexistent'));
        self::assertFalse($themeRepository->existsByNormalizedNameExcludingId('architecture backend', $theme1Id));
        self::assertTrue($themeRepository->existsByNormalizedNameExcludingId('architecture backend', $theme2Id));

        // Missing IDs return null
        self::assertNull($themeRepository->findById(ThemeId::generate()));
        self::assertNull($questionRepository->findById(QuestionId::generate()));
    }

    public function testDbalThemeAndQuestionFindersFilterAndSortDeterministically(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $themeFinder = $container->get(QuestionThemeFinderInterface::class);
        $questionFinder = $container->get(QuestionFinderInterface::class);

        $createdAt = new \DateTimeImmutable('2026-02-01T12:00:00+02:00');
        $updatedAt = new \DateTimeImmutable('2026-02-01T13:30:00+02:00');
        $themeHighId = ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02');
        $themeLowId = ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01');
        $themeHiddenId = ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b03');

        // Two themes with same display_order to verify id ASC tie-breaker
        $themeHigh = QuestionTheme::create($themeHighId, ThemeName::fromString('Zeta'), DisplayOrder::fromInt(1), $createdAt);
        $themeLow = QuestionTheme::create($themeLowId, ThemeName::fromString('Alpha Initial'), DisplayOrder::fromInt(1), $createdAt);
        $themeLow->rename(ThemeName::fromString('Alpha'), DisplayOrder::fromInt(1), $updatedAt);
        $themeHidden = QuestionTheme::create($themeHiddenId, ThemeName::fromString('Hidden Theme'), DisplayOrder::fromInt(0), $createdAt);
        $themeHidden->hide($createdAt);

        $questionId = QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11');
        $question = Question::create(
            $questionId,
            $themeLow,
            QuestionLabel::fromString('Initial question'),
            RoleTarget::ALL,
            false,
            DisplayOrder::fromInt(3),
            $createdAt,
        );
        $question->update(
            $themeLow,
            QuestionLabel::fromString('How do transactions work?'),
            RoleTarget::ALL,
            false,
            DisplayOrder::fromInt(3),
            $updatedAt,
        );

        $em->persist($themeHigh);
        $em->persist($themeLow);
        $em->persist($themeHidden);
        $em->persist($question);
        $em->flush();
        $em->clear();

        // findAll unfiltered: Hidden (order 0), Low (order 1, low id), High (order 1, high id)
        $all = $themeFinder->findAll();
        self::assertSame(
            [$themeHiddenId->toString(), $themeLowId->toString(), $themeHighId->toString()],
            array_map(static fn ($view): string => $view->id, $all),
        );

        // findAll filtered by status
        $visible = $themeFinder->findAll(ThemeStatus::VISIBLE);
        self::assertSame(
            [$themeLowId->toString(), $themeHighId->toString()],
            array_map(static fn ($view): string => $view->id, $visible),
        );

        $hidden = $themeFinder->findAll(ThemeStatus::HIDDEN);
        self::assertSame([$themeHiddenId->toString()], array_map(static fn ($view): string => $view->id, $hidden));

        // findById on theme & question with UTC normalization from +02:00
        $themeView = $themeFinder->findById($themeLowId);
        self::assertNotNull($themeView);
        self::assertSame('Alpha', $themeView->name);
        self::assertSame('VISIBLE', $themeView->status);
        self::assertSame('2026-02-01T10:00:00+00:00', $themeView->createdAt);
        self::assertSame('2026-02-01T11:30:00+00:00', $themeView->updatedAt);
        self::assertNull($themeFinder->findById(ThemeId::generate()));

        $questionView = $questionFinder->findById($questionId);
        self::assertNotNull($questionView);
        self::assertSame($themeLowId->toString(), $questionView->themeId);
        self::assertSame('Alpha', $questionView->themeName);
        self::assertSame('How do transactions work?', $questionView->label);
        self::assertSame('ALL', $questionView->roleTarget);
        self::assertFalse($questionView->required);
        self::assertSame(3, $questionView->displayOrder);
        self::assertSame('ACTIVE', $questionView->status);
        self::assertSame('2026-02-01T10:00:00+00:00', $questionView->createdAt);
        self::assertSame('2026-02-01T11:30:00+00:00', $questionView->updatedAt);
        self::assertNull($questionFinder->findById(QuestionId::generate()));
    }

    public function testDbalTemplatePreviewFinderFiltersVisibilityStatusRoleTargetAndOrdersDeterministically(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $previewFinder = $container->get(TemplatePreviewFinderInterface::class);

        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');

        // Two visible themes with tied display_order=1 to test theme.id ASC tie-breaker, plus one hidden theme
        $themeA = QuestionTheme::create(ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c01'), ThemeName::fromString('Theme A'), DisplayOrder::fromInt(1), $now);
        $themeB = QuestionTheme::create(ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c02'), ThemeName::fromString('Theme B'), DisplayOrder::fromInt(1), $now);
        $themeHidden = QuestionTheme::create(ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c00'), ThemeName::fromString('Hidden'), DisplayOrder::fromInt(0), $now);
        $themeHidden->hide($now);

        // Theme A questions (two with tied display_order=1 to test question.id ASC tie-breaker)
        $qA2 = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d02'), $themeA, QuestionLabel::fromString('A BACK tied high'), RoleTarget::BACK, true, DisplayOrder::fromInt(1), $now);
        $qA1 = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d01'), $themeA, QuestionLabel::fromString('A ALL tied low'), RoleTarget::ALL, false, DisplayOrder::fromInt(1), $now);
        $qAFront = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d03'), $themeA, QuestionLabel::fromString('A FRONT'), RoleTarget::FRONT, true, DisplayOrder::fromInt(2), $now);
        $qAInactive = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d04'), $themeA, QuestionLabel::fromString('A INACTIVE'), RoleTarget::ALL, true, DisplayOrder::fromInt(0), $now);
        $qAInactive->deactivate($now);

        // Theme B questions
        $qBBack = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d05'), $themeB, QuestionLabel::fromString('B BACK'), RoleTarget::BACK, false, DisplayOrder::fromInt(0), $now);
        $qBFront = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d06'), $themeB, QuestionLabel::fromString('B FRONT'), RoleTarget::FRONT, true, DisplayOrder::fromInt(1), $now);

        // Hidden theme active question (must be excluded)
        $qHidden = Question::create(QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4d07'), $themeHidden, QuestionLabel::fromString('Hidden ALL'), RoleTarget::ALL, true, DisplayOrder::fromInt(0), $now);

        foreach ([$themeA, $themeB, $themeHidden, $qA2, $qA1, $qAFront, $qAInactive, $qBBack, $qBFront, $qHidden] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $em->clear();

        $backSnapshots = $previewFinder->findActiveQuestionsForProfile(TemplateProfile::BACK);
        self::assertSame(
            ['A ALL tied low', 'A BACK tied high', 'B BACK'],
            array_map(static fn (TemplateQuestionSnapshot $s): string => $s->label, $backSnapshots),
        );
        self::assertFalse($backSnapshots[0]->required);
        self::assertTrue($backSnapshots[1]->required);

        $frontSnapshots = $previewFinder->findActiveQuestionsForProfile(TemplateProfile::FRONT);
        self::assertSame(
            ['A ALL tied low', 'A FRONT', 'B FRONT'],
            array_map(static fn (TemplateQuestionSnapshot $s): string => $s->label, $frontSnapshots),
        );
    }

    public function testDbalQuestionThemeSummaryDataLoaderBatchLoadsAndResetsCacheOnPreload(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $loader = $container->get(QuestionThemeSummaryDataLoaderInterface::class);

        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');
        $theme1 = QuestionTheme::create(ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4e01'), ThemeName::fromString('Backend'), DisplayOrder::fromInt(1), $now);
        $theme2 = QuestionTheme::create(ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4e02'), ThemeName::fromString('Frontend'), DisplayOrder::fromInt(2), $now);
        $theme2->hide($now);

        $em->persist($theme1);
        $em->persist($theme2);
        $em->flush();
        $em->clear();

        // Batch load both (with duplicate IDs)
        $loader->preload([$theme1->id()->toString(), $theme2->id()->toString(), $theme1->id()->toString()]);

        $summary1 = $loader->resolve($theme1->id()->toString());
        self::assertSame('Backend', $summary1->name);
        self::assertSame('VISIBLE', $summary1->status);
        self::assertSame(1, $summary1->displayOrder);

        $summary2 = $loader->resolve($theme2->id()->toString());
        self::assertSame('Frontend', $summary2->name);
        self::assertSame('HIDDEN', $summary2->status);
        self::assertSame(2, $summary2->displayOrder);

        // Second preload with only theme2 must clear theme1 from cache (fail-closed OutOfBoundsException)
        $loader->preload([$theme2->id()->toString()]);
        try {
            $loader->resolve($theme1->id()->toString());
            self::fail('Expected OutOfBoundsException for evicted theme1.');
        } catch (\OutOfBoundsException) {
            // Expected
        }
        self::assertSame('Frontend', $loader->resolve($theme2->id()->toString())->name);

        // Empty preload clears cache completely
        $loader->preload([]);
        try {
            $loader->resolve($theme2->id()->toString());
            self::fail('Expected OutOfBoundsException after empty preload.');
        } catch (\OutOfBoundsException) {
            // Expected
        }

        // ResetInterface::reset() clears cache between FrankenPHP worker requests
        $loader->preload([$theme1->id()->toString()]);
        self::assertSame('Backend', $loader->resolve($theme1->id()->toString())->name);

        $loader->reset();
        $this->expectException(\OutOfBoundsException::class);
        $loader->resolve($theme1->id()->toString());
    }

    public function testDomainEventsArePublishedToAsyncMessengerTransport(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $commandBus = $container->get(CommandBusInterface::class);
        /** @var InMemoryTransport $asyncTransport */
        $asyncTransport = $container->get('messenger.transport.async');
        $asyncTransport->reset();

        $lead = new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet(
                new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Create),
                new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Update),
                new Permission(QuestionCatalogPermissionNode::Question, Action::Create),
                new Permission(QuestionCatalogPermissionNode::Question, Action::Update),
            ),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );

        $themeId = ThemeId::generate()->toString();
        $questionId = QuestionId::generate()->toString();

        $commandBus->dispatch(new CreateQuestionThemeCommand($lead, $themeId, 'Events Theme', 1));
        $commandBus->dispatch(new RenameQuestionThemeCommand($lead, $themeId, 'Events Theme Renamed', 2));
        $commandBus->dispatch(new HideQuestionThemeCommand($lead, $themeId));
        $commandBus->dispatch(new CreateQuestionCommand($lead, $questionId, $themeId, 'Explain outbox pattern', RoleTarget::BACK, true, 1));
        $commandBus->dispatch(new UpdateQuestionCommand($lead, $questionId, $themeId, 'Explain transactional outbox', RoleTarget::ALL, false, 2));
        $commandBus->dispatch(new DeactivateQuestionCommand($lead, $questionId));

        $sent = $asyncTransport->getSent();
        self::assertCount(6, $sent);
        self::assertInstanceOf(QuestionThemeWasCreated::class, $sent[0]->getMessage());
        self::assertInstanceOf(QuestionThemeWasRenamed::class, $sent[1]->getMessage());
        self::assertInstanceOf(QuestionThemeVisibilityWasChanged::class, $sent[2]->getMessage());
        self::assertInstanceOf(QuestionWasCreated::class, $sent[3]->getMessage());
        self::assertInstanceOf(QuestionWasUpdated::class, $sent[4]->getMessage());
        self::assertInstanceOf(QuestionStatusWasChanged::class, $sent[5]->getMessage());
    }
}
