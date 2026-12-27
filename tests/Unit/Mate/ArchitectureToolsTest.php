<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mate;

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
        $this->scanner = new ProjectClassScanner(\dirname(__DIR__, 3));
    }

    #[Test]
    public function architectureOverviewMapsBoundedContextsAndLayers(): void
    {
        $tool = new ArchitectureOverviewTool($this->scanner);

        $full = $tool->buildOverview();
        self::assertContains('User', $this->asArray($full['bounded_contexts']));
        self::assertTrue($full['has_shared_kernel']);
        $fullContexts = $this->asArray($full['contexts']);
        self::assertArrayHasKey('User', $fullContexts);
        self::assertArrayHasKey('Shared', $fullContexts);

        $userDomain = $tool->buildOverview(context: 'User', layer: 'Domain');
        $userContexts = $this->asArray($userDomain['contexts']);
        self::assertSame(['User'], array_keys($userContexts));
        $userLayers = $this->asArray($userContexts['User']);
        self::assertSame(['Domain'], array_keys($userLayers));
        $domainStereotypes = $this->asArray($userLayers['Domain']);
        self::assertArrayHasKey('AggregateRoot', $domainStereotypes);
        self::assertArrayHasKey('RepositoryPort', $domainStereotypes);

        $decodedResource = json_decode($tool->resource(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decodedResource);
        self::assertContains('User', $this->asArray($decodedResource['bounded_contexts']));
    }

    #[Test]
    public function cqrsCatalogPairsCommandsAndQueriesWithHandlers(): void
    {
        $tool = new CqrsCatalogTool($this->scanner);

        $catalog = $tool->buildCatalog(context: 'User');
        $summary = $this->asArray($catalog['summary']);
        self::assertGreaterThanOrEqual(3, $summary['command_count']);
        self::assertGreaterThanOrEqual(2, $summary['query_count']);
        self::assertSame([], $catalog['unhandled_messages']);

        $createCommand = $this->findByKey($this->asRecordList($catalog['commands']), 'class', CreateUserCommand::class);
        self::assertNotNull($createCommand);
        self::assertFalse($createCommand['async']);
        $commandHandlers = $this->asRecordList($createCommand['handlers']);
        self::assertCount(1, $commandHandlers);
        self::assertSame(CreateUserHandler::class, $commandHandlers[0]['class']);

        $getUserQuery = $this->findByKey($this->asRecordList($catalog['queries']), 'class', GetUserQuery::class);
        self::assertNotNull($getUserQuery);
        self::assertCount(1, $this->asRecordList($getUserQuery['handlers']));

        $commandsOnly = $tool->buildCatalog(context: 'User', type: 'command');
        self::assertNotEmpty($commandsOnly['commands']);
        self::assertSame([], $commandsOnly['queries']);
    }

    #[Test]
    public function portsAndAdaptersMapsInterfacesToConcreteImplementations(): void
    {
        $tool = new PortsAndAdaptersTool($this->scanner);

        $map = $tool->buildMap(context: 'User');
        $summary = $this->asArray($map['summary']);
        self::assertSame(0, $summary['unimplemented_port_count']);

        $ports = $this->asRecordList($map['ports']);
        $repoPort = $this->findByKey($ports, 'port', UserRepository::class);
        self::assertNotNull($repoPort);
        self::assertSame('RepositoryPort', $repoPort['stereotype']);
        self::assertNotEmpty($repoPort['adapters']);

        $finderPort = $this->findByKey($ports, 'port', UserFinderInterface::class);
        self::assertNotNull($finderPort);
        self::assertSame('FinderPort', $finderPort['stereotype']);
        self::assertNotEmpty($finderPort['adapters']);

        $idGeneratorPort = $this->findByKey($ports, 'port', IdGenerator::class);
        self::assertNotNull($idGeneratorPort);
        $idGeneratorAdapters = $this->asRecordList($idGeneratorPort['adapters']);
        self::assertSame(SymfonyUuidGenerator::class, $idGeneratorAdapters[0]['class']);
    }

    #[Test]
    public function problemCatalogListsProblemTypesProvidersResolversAndExceptions(): void
    {
        $tool = new ProblemCatalogTool($this->scanner);

        $catalog = $tool->buildCatalog(context: 'User');
        self::assertCount(\count(UserProblemType::cases()), $this->asArray($catalog['problem_types']));
        self::assertNotEmpty($catalog['providers']);
        self::assertNotEmpty($catalog['domain_exceptions']);

        $resolver = $this->findByKey($this->asRecordList($catalog['resolvers']), 'class', UserDomainExceptionResolver::class);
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
        $check = $this->asArray($report['check']);
        self::assertTrue($check['passed']);
        self::assertSame(0, $check['violation_count']);
        self::assertSame([], $check['violations']);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function asArray(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function asRecordList(mixed $value): array
    {
        self::assertIsArray($value);
        self::assertTrue(array_is_list($value));

        $records = [];
        foreach ($value as $item) {
            self::assertIsArray($item);
            $record = [];
            foreach ($item as $key => $field) {
                self::assertIsString($key);
                $record[$key] = $field;
            }
            $records[] = $record;
        }

        return $records;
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
