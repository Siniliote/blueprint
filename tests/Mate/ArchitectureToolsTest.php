<?php

declare(strict_types=1);

namespace App\Tests\Mate;

use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\CreateUserHandler;
use App\User\Application\Query\GetUserQuery;
use App\User\Application\Query\UserFinderInterface;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\Service\IdGenerator;
use App\User\Infrastructure\Id\SymfonyUuidGenerator;
use App\User\Infrastructure\Problem\UserProblemType;
use App\User\Infrastructure\Resolver\UserDomainExceptionResolver;
use Mate\Capability\ArchitectureOverviewTool;
use Mate\Capability\ArchitectureRulesTool;
use Mate\Capability\CqrsCatalogTool;
use Mate\Capability\PortsAndAdaptersTool;
use Mate\Capability\ProblemCatalogTool;
use Mate\Service\ProjectClassScanner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArchitectureToolsTest extends TestCase
{
    private ProjectClassScanner $scanner;

    protected function setUp(): void
    {
        $this->scanner = new ProjectClassScanner(\dirname(__DIR__, 2));
    }

    #[Test]
    public function architectureOverviewMapsBoundedContextsAndLayers(): void
    {
        $tool = new ArchitectureOverviewTool($this->scanner);

        $full = $tool->buildOverview();
        self::assertContains('User', $full['bounded_contexts']);
        self::assertTrue($full['has_shared_kernel']);
        self::assertArrayHasKey('User', $full['contexts']);
        self::assertArrayHasKey('Shared', $full['contexts']);

        $userDomain = $tool->buildOverview(context: 'User', layer: 'Domain');
        self::assertSame(['User'], array_keys($userDomain['contexts']));
        self::assertSame(['Domain'], array_keys($userDomain['contexts']['User']));
        self::assertArrayHasKey('AggregateRoot', $userDomain['contexts']['User']['Domain']);
        self::assertArrayHasKey('RepositoryPort', $userDomain['contexts']['User']['Domain']);

        $decodedResource = json_decode($tool->resource(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decodedResource);
        self::assertContains('User', $decodedResource['bounded_contexts']);
    }

    #[Test]
    public function cqrsCatalogPairsCommandsAndQueriesWithHandlers(): void
    {
        $tool = new CqrsCatalogTool($this->scanner);

        $catalog = $tool->buildCatalog(context: 'User');
        self::assertGreaterThanOrEqual(3, $catalog['summary']['command_count']);
        self::assertGreaterThanOrEqual(2, $catalog['summary']['query_count']);
        self::assertSame([], $catalog['unhandled_messages']);

        $createCommand = $this->findByKey($catalog['commands'], 'class', CreateUserCommand::class);
        self::assertNotNull($createCommand);
        self::assertFalse($createCommand['async']);
        self::assertCount(1, $createCommand['handlers']);
        self::assertSame(CreateUserHandler::class, $createCommand['handlers'][0]['class']);

        $getUserQuery = $this->findByKey($catalog['queries'], 'class', GetUserQuery::class);
        self::assertNotNull($getUserQuery);
        self::assertCount(1, $getUserQuery['handlers']);

        $commandsOnly = $tool->buildCatalog(context: 'User', type: 'command');
        self::assertNotEmpty($commandsOnly['commands']);
        self::assertSame([], $commandsOnly['queries']);
    }

    #[Test]
    public function portsAndAdaptersMapsInterfacesToConcreteImplementations(): void
    {
        $tool = new PortsAndAdaptersTool($this->scanner);

        $map = $tool->buildMap(context: 'User');
        self::assertSame(0, $map['summary']['unimplemented_port_count']);

        $repoPort = $this->findByKey($map['ports'], 'port', UserRepository::class);
        self::assertNotNull($repoPort);
        self::assertSame('RepositoryPort', $repoPort['stereotype']);
        self::assertNotEmpty($repoPort['adapters']);

        $finderPort = $this->findByKey($map['ports'], 'port', UserFinderInterface::class);
        self::assertNotNull($finderPort);
        self::assertSame('FinderPort', $finderPort['stereotype']);
        self::assertNotEmpty($finderPort['adapters']);

        $idGeneratorPort = $this->findByKey($map['ports'], 'port', IdGenerator::class);
        self::assertNotNull($idGeneratorPort);
        self::assertSame(SymfonyUuidGenerator::class, $idGeneratorPort['adapters'][0]['class']);
    }

    #[Test]
    public function problemCatalogListsProblemTypesProvidersResolversAndExceptions(): void
    {
        $tool = new ProblemCatalogTool($this->scanner);

        $catalog = $tool->buildCatalog(context: 'User');
        self::assertCount(\count(UserProblemType::cases()), $catalog['problem_types']);
        self::assertNotEmpty($catalog['providers']);
        self::assertNotEmpty($catalog['domain_exceptions']);

        $resolver = $this->findByKey($catalog['resolvers'], 'class', UserDomainExceptionResolver::class);
        self::assertNotNull($resolver);
        self::assertSame(85, $resolver['priority']);
    }

    #[Test]
    public function architectureRulesReportsDeclaredRulesAndRunsPhpArkitect(): void
    {
        $tool = new ArchitectureRulesTool($this->scanner);

        $report = $tool->buildReport(runCheck: true);
        self::assertSame('phparkitect.php', $report['config_file']);
        self::assertGreaterThanOrEqual(9, $report['rule_count']);
        self::assertTrue($report['check']['passed']);
        self::assertSame(0, $report['check']['violation_count']);
        self::assertSame([], $report['check']['violations']);
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return ?array<string, mixed>
     */
    private function findByKey(array $items, string $key, string $value): ?array
    {
        foreach ($items as $item) {
            if (($item[$key] ?? null) === $value) {
                return $item;
            }
        }

        return null;
    }
}
