<?php

declare(strict_types=1);

namespace Mate\Service;

use App\Shared\Application\Bus\AsyncCommand;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Bus\Attribute\AsEventListener;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Problem\ProblemTypeInterface;
use App\Shared\Problem\ProblemTypeProviderInterface;
use Symfony\Component\Finder\Finder;

/**
 * Discovers and classifies PHP classes under the application src/ directory.
 */
final readonly class ProjectClassScanner
{
    private const array EXCLUDED_TOP_LEVEL = [
        'DataFixtures',
        'Kernel',
        'Migrations',
    ];

    private const array KNOWN_LAYERS = [
        'Domain',
        'Application',
        'Infrastructure',
        'UserInterface',
        'Presentation',
        'Problem',
        'Utility',
    ];

    public function __construct(
        private string $rootDir,
        private string $srcRelativePath = 'src',
        private string $baseNamespace = 'App\\',
    ) {
    }

    /**
     * @return list<\ReflectionClass<object>>
     */
    public function scan(?string $context = null, ?string $layer = null): array
    {
        $srcDir = rtrim($this->rootDir, '/').'/'.trim($this->srcRelativePath, '/');
        if (!is_dir($srcDir)) {
            return [];
        }

        $finder = (new Finder())
            ->files()
            ->in($srcDir)
            ->name('*.php')
            ->sortByName();

        $classes = [];
        foreach ($finder as $file) {
            $relativePath = str_replace('\\', '/', $file->getRelativePathname());
            $fqcn = $this->baseNamespace.str_replace('/', '\\', substr($relativePath, 0, -4));

            if ($this->isExcludedTopLevel($fqcn)) {
                continue;
            }

            if (!class_exists($fqcn) && !interface_exists($fqcn) && !trait_exists($fqcn) && !enum_exists($fqcn)) {
                continue;
            }

            /** @var class-string<object> $fqcn */
            $reflection = new \ReflectionClass($fqcn);

            if (null !== $context && 0 !== strcasecmp($this->boundedContext($fqcn), $context)) {
                continue;
            }

            $detectedLayer = $this->layer($fqcn);
            if (null !== $layer && (null === $detectedLayer || 0 !== strcasecmp($detectedLayer, $layer))) {
                continue;
            }

            $classes[] = $reflection;
        }

        usort($classes, static fn (\ReflectionClass $a, \ReflectionClass $b): int => $a->getName() <=> $b->getName());

        return $classes;
    }

    public function boundedContext(string $fqcn): string
    {
        $segments = $this->relativeSegments($fqcn);

        return $segments[0] ?? 'Unknown';
    }

    public function layer(string $fqcn): ?string
    {
        $segments = $this->relativeSegments($fqcn);

        if (isset($segments[1]) && \in_array($segments[1], self::KNOWN_LAYERS, true)) {
            return $segments[1];
        }

        if (isset($segments[0]) && \in_array($segments[0], self::KNOWN_LAYERS, true)) {
            return $segments[0];
        }

        return null;
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    public function kind(\ReflectionClass $class): string
    {
        if ($class->isEnum()) {
            return 'enum';
        }

        if ($class->isInterface()) {
            return 'interface';
        }

        if ($class->isTrait()) {
            return 'trait';
        }

        return 'class';
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    public function stereotype(\ReflectionClass $class): string
    {
        $name = $class->getName();

        if ($class->isEnum() && $class->implementsInterface(ProblemTypeInterface::class)) {
            return 'ProblemType';
        }

        if (!$class->isInterface() && !$class->isAbstract()) {
            if ($class->implementsInterface(ProblemTypeProviderInterface::class)) {
                return 'ProblemTypeProvider';
            }

            if ($class->implementsInterface(ProblemResolverInterface::class)) {
                return 'ProblemResolver';
            }

            if ($class->isSubclassOf(AggregateRoot::class)) {
                return 'AggregateRoot';
            }

            if ($class->implementsInterface(DomainEvent::class)) {
                return 'DomainEvent';
            }

            if ($class->implementsInterface(AsyncCommand::class)) {
                return 'AsyncCommand';
            }

            if ($class->implementsInterface(Command::class)) {
                return 'Command';
            }

            if ($class->implementsInterface(Query::class)) {
                return 'Query';
            }

            if ([] !== $class->getAttributes(AsCommandHandler::class)) {
                return 'CommandHandler';
            }

            if ([] !== $class->getAttributes(AsQueryHandler::class)) {
                return 'QueryHandler';
            }

            if ([] !== $class->getAttributes(AsEventListener::class)) {
                return 'EventListener';
            }
        }

        return match (true) {
            str_contains($name, '\\Domain\\ValueObject\\') => 'ValueObject',
            str_contains($name, '\\Domain\\Entity\\') => 'Entity',
            str_contains($name, '\\Domain\\Exception\\') => 'DomainException',
            str_contains($name, '\\Domain\\Repository\\') && $class->isInterface() => 'RepositoryPort',
            str_contains($name, '\\Domain\\Service\\') => $class->isInterface() ? 'DomainServicePort' : 'DomainService',
            str_contains($name, '\\Application\\Query\\') && $class->isInterface() => 'FinderPort',
            str_contains($name, '\\Application\\DTO\\') => 'DTO',
            str_contains($name, '\\Application\\Bus\\') && $class->isInterface() => 'BusPort',
            str_contains($name, '\\UserInterface\\Http\\Controller\\') || str_ends_with($name, 'Controller') => 'Controller',
            str_contains($name, '\\UserInterface\\Http\\Payload\\') => 'Payload',
            str_contains($name, '\\UserInterface\\OpenApi\\') => 'OpenApiSchema',
            str_contains($name, '\\Infrastructure\\Persistence\\Doctrine\\') => 'DoctrineAdapter',
            str_contains($name, '\\Infrastructure\\Validation\\') => 'Validation',
            default => 'Other',
        };
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    public function relativeFilePath(\ReflectionClass $class): ?string
    {
        $fileName = $class->getFileName();
        if (false === $fileName) {
            return null;
        }

        $prefix = rtrim($this->rootDir, '/').'/';
        $normalizedFile = str_replace('\\', '/', $fileName);
        $normalizedPrefix = str_replace('\\', '/', $prefix);

        if (str_starts_with($normalizedFile, $normalizedPrefix)) {
            return substr($normalizedFile, \strlen($normalizedPrefix));
        }

        return $normalizedFile;
    }

    public function formatType(?\ReflectionType $type): string
    {
        if (null === $type) {
            return 'mixed';
        }

        if ($type instanceof \ReflectionNamedType) {
            $name = $type->getName();

            return ($type->allowsNull() && 'mixed' !== $name && 'null' !== $name ? '?' : '').$name;
        }

        if ($type instanceof \ReflectionUnionType) {
            return implode('|', array_map($this->formatType(...), $type->getTypes()));
        }

        if ($type instanceof \ReflectionIntersectionType) {
            return implode('&', array_map($this->formatType(...), $type->getTypes()));
        }

        return 'mixed';
    }

    public function rootDir(): string
    {
        return $this->rootDir;
    }

    private function isExcludedTopLevel(string $fqcn): bool
    {
        $segments = $this->relativeSegments($fqcn);

        return isset($segments[0]) && \in_array($segments[0], self::EXCLUDED_TOP_LEVEL, true);
    }

    /**
     * @return list<string>
     */
    private function relativeSegments(string $fqcn): array
    {
        $trimmed = str_starts_with($fqcn, $this->baseNamespace)
            ? substr($fqcn, \strlen($this->baseNamespace))
            : $fqcn;

        return array_values(array_filter(explode('\\', $trimmed), static fn (string $s): bool => '' !== $s));
    }
}
