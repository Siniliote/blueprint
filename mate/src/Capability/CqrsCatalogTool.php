<?php

declare(strict_types=1);

namespace Mate\Capability;

use App\Shared\Application\Bus\AsyncCommand;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Bus\Attribute\AsEventListener;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\Query;
use Mate\Service\ProjectClassScanner;
use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\AI\Mate\Encoding\ResponseEncoder;

/**
 * Introspects CQRS commands, queries, handlers, and domain event listeners.
 */
final readonly class CqrsCatalogTool
{
    public function __construct(
        private ProjectClassScanner $scanner,
    ) {
    }

    /**
     * @api
     *
     * @param ?string $boundedContext Optional bounded context filter (e.g. "User").
     * @param ?string $type           optional message filter: "command", "query", or "event"
     */
    #[MateTool(
        name: 'architecture-cqrs-catalog',
        title: 'CQRS Catalog',
        description: 'Lists CQRS commands, queries, handlers, domain event listeners, and detects unhandled messages.',
    )]
    public function catalog(?string $boundedContext = null, ?string $type = null): string
    {
        return ResponseEncoder::encode($this->buildCatalog($boundedContext, $type));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildCatalog(?string $context = null, ?string $type = null): array
    {
        $allClasses = $this->scanner->scan();

        $commandHandlersByMessage = [];
        $queryHandlersByMessage = [];
        $eventListeners = [];

        foreach ($allClasses as $class) {
            if ($class->isInterface() || $class->isAbstract() || $class->isTrait()) {
                continue;
            }

            if ([] !== $class->getAttributes(AsCommandHandler::class)) {
                $handled = $this->extractHandledMessage($class);
                if (null !== $handled) {
                    $commandHandlersByMessage[$handled['message']][] = [
                        'class' => $class->getName(),
                        'short_name' => $class->getShortName(),
                        'context' => $this->scanner->boundedContext($class->getName()),
                        'return_type' => $handled['return_type'],
                        'dependencies' => $this->extractConstructorDependencies($class),
                        'file' => $this->scanner->relativeFilePath($class),
                    ];
                }
            }

            if ([] !== $class->getAttributes(AsQueryHandler::class)) {
                $handled = $this->extractHandledMessage($class);
                if (null !== $handled) {
                    $queryHandlersByMessage[$handled['message']][] = [
                        'class' => $class->getName(),
                        'short_name' => $class->getShortName(),
                        'context' => $this->scanner->boundedContext($class->getName()),
                        'return_type' => $handled['return_type'],
                        'dependencies' => $this->extractConstructorDependencies($class),
                        'file' => $this->scanner->relativeFilePath($class),
                    ];
                }
            }

            if ([] !== $class->getAttributes(AsEventListener::class)) {
                $ctx = $this->scanner->boundedContext($class->getName());
                if (null === $context || 0 === strcasecmp($ctx, $context)) {
                    $handled = $this->extractHandledMessage($class);
                    $eventListeners[] = [
                        'class' => $class->getName(),
                        'short_name' => $class->getShortName(),
                        'context' => $ctx,
                        'event' => $handled['message'] ?? null,
                        'dependencies' => $this->extractConstructorDependencies($class),
                        'file' => $this->scanner->relativeFilePath($class),
                    ];
                }
            }
        }

        $commands = [];
        $queries = [];
        $unhandled = [];

        foreach ($allClasses as $class) {
            if ($class->isInterface() || $class->isAbstract() || $class->isTrait()) {
                continue;
            }

            $ctx = $this->scanner->boundedContext($class->getName());
            if (null !== $context && 0 !== strcasecmp($ctx, $context)) {
                continue;
            }

            if ($class->implementsInterface(Command::class)) {
                $handlers = $commandHandlersByMessage[$class->getName()] ?? [];
                if ([] === $handlers) {
                    $unhandled[] = $class->getName();
                }

                $commands[] = [
                    'context' => $ctx,
                    'class' => $class->getName(),
                    'short_name' => $class->getShortName(),
                    'async' => $class->implementsInterface(AsyncCommand::class),
                    'properties' => $this->extractProperties($class),
                    'handlers' => $handlers,
                    'file' => $this->scanner->relativeFilePath($class),
                ];
            }

            if ($class->implementsInterface(Query::class)) {
                $handlers = $queryHandlersByMessage[$class->getName()] ?? [];
                if ([] === $handlers) {
                    $unhandled[] = $class->getName();
                }

                $returnType = $handlers[0]['return_type'] ?? $this->extractGenericQueryReturnType($class);

                $queries[] = [
                    'context' => $ctx,
                    'class' => $class->getName(),
                    'short_name' => $class->getShortName(),
                    'return_type' => $returnType,
                    'properties' => $this->extractProperties($class),
                    'handlers' => $handlers,
                    'file' => $this->scanner->relativeFilePath($class),
                ];
            }
        }

        $normalizedType = null !== $type ? strtolower($type) : null;

        return [
            'summary' => [
                'command_count' => \count($commands),
                'query_count' => \count($queries),
                'event_listener_count' => \count($eventListeners),
                'unhandled_count' => \count($unhandled),
            ],
            'commands' => null === $normalizedType || 'command' === $normalizedType ? $commands : [],
            'queries' => null === $normalizedType || 'query' === $normalizedType ? $queries : [],
            'event_listeners' => null === $normalizedType || 'event' === $normalizedType ? $eventListeners : [],
            'unhandled_messages' => $unhandled,
        ];
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return ?array{message: string, return_type: string}
     */
    private function extractHandledMessage(\ReflectionClass $class): ?array
    {
        if (!$class->hasMethod('__invoke')) {
            return null;
        }

        $method = $class->getMethod('__invoke');
        $params = $method->getParameters();
        if ([] === $params) {
            return null;
        }

        $firstParamType = $params[0]->getType();
        if (!$firstParamType instanceof \ReflectionNamedType) {
            return null;
        }

        return [
            'message' => $firstParamType->getName(),
            'return_type' => $this->scanner->formatType($method->getReturnType()),
        ];
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return list<array{name: string, type: string, nullable: bool, has_default: bool}>
     */
    private function extractProperties(\ReflectionClass $class): array
    {
        $properties = [];
        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $type = $property->getType();
            $properties[] = [
                'name' => $property->getName(),
                'type' => $this->scanner->formatType($type),
                'nullable' => $type?->allowsNull() ?? true,
                'has_default' => $property->hasDefaultValue(),
            ];
        }

        return $properties;
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return list<array{name: string, type: string}>
     */
    private function extractConstructorDependencies(\ReflectionClass $class): array
    {
        $constructor = $class->getConstructor();
        if (null === $constructor) {
            return [];
        }

        $dependencies = [];
        foreach ($constructor->getParameters() as $param) {
            $dependencies[] = [
                'name' => $param->getName(),
                'type' => $this->scanner->formatType($param->getType()),
            ];
        }

        return $dependencies;
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    private function extractGenericQueryReturnType(\ReflectionClass $class): ?string
    {
        $doc = $class->getDocComment();
        if (false === $doc) {
            return null;
        }

        if (1 === preg_match('/@implements\s+Query<([^>]+)>/', $doc, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }
}
