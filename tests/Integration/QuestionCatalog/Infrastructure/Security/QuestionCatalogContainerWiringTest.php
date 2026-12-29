<?php

declare(strict_types=1);

namespace App\Tests\Integration\QuestionCatalog\Infrastructure\Security;

use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Service\QuestionCatalogIdGenerator;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\QuestionIdType;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\QuestionLabelType;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\ThemeIdType;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\ThemeNameType;
use App\QuestionCatalog\Infrastructure\Problem\QuestionCatalogProblemType;
use App\Shared\Domain\Security\PermissionCatalog;
use App\Shared\Problem\ProblemTypeCatalog;
use App\User\Domain\Security\UserPermissionNode;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class QuestionCatalogContainerWiringTest extends KernelTestCase
{
    public function testPermissionCatalogRegistersUniqueQuestionCatalogNodesAlongsideExistingNodes(): void
    {
        self::bootKernel();

        $catalog = self::getContainer()->get(PermissionCatalog::class);

        self::assertSame(UserPermissionNode::User, $catalog->findNode('user'));
        self::assertSame(QuestionCatalogPermissionNode::QuestionTheme, $catalog->findNode('question_theme'));
        self::assertSame(QuestionCatalogPermissionNode::Question, $catalog->findNode('question'));
        self::assertSame(QuestionCatalogPermissionNode::QuestionTemplate, $catalog->findNode('question_template'));

        $allValues = array_map(
            static fn ($node): string => $node->value(),
            $catalog->all(),
        );
        self::assertSame($allValues, array_values(array_unique($allValues)));
    }

    public function testCustomDbalTypesAreAutoRegistered(): void
    {
        self::bootKernel();

        $connection = self::getContainer()->get(Connection::class);
        $typeProvider = $connection->getConfiguration()->getTypeProvider();

        self::assertTrue($typeProvider->has(ThemeIdType::NAME));
        self::assertInstanceOf(ThemeIdType::class, $typeProvider->get(ThemeIdType::NAME));

        self::assertTrue($typeProvider->has(QuestionIdType::NAME));
        self::assertInstanceOf(QuestionIdType::class, $typeProvider->get(QuestionIdType::NAME));

        self::assertTrue($typeProvider->has(ThemeNameType::NAME));
        self::assertInstanceOf(ThemeNameType::class, $typeProvider->get(ThemeNameType::NAME));

        self::assertTrue($typeProvider->has(QuestionLabelType::NAME));
        self::assertInstanceOf(QuestionLabelType::class, $typeProvider->get(QuestionLabelType::NAME));
    }

    public function testProblemTypeCatalogAndIdGeneratorAreWired(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $problemCatalog = $container->get(ProblemTypeCatalog::class);

        foreach (QuestionCatalogProblemType::cases() as $problemType) {
            self::assertSame($problemType, $problemCatalog->findBySlug($problemType->slug()));
        }

        $idGenerator = $container->get(QuestionCatalogIdGenerator::class);
        self::assertFalse($idGenerator->nextThemeId()->equals($idGenerator->nextThemeId()));
        self::assertFalse($idGenerator->nextQuestionId()->equals($idGenerator->nextQuestionId()));
    }
}
