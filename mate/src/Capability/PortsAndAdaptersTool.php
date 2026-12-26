<?php

declare(strict_types=1);

namespace Mate\Capability;

use Mate\Service\ProjectClassScanner;
use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\AI\Mate\Encoding\ResponseEncoder;

/**
 * Maps architectural ports (Domain/Application interfaces) to their concrete adapters.
 */
final readonly class PortsAndAdaptersTool
{
    private const array PORT_STEREOTYPES = [
        'RepositoryPort',
        'DomainServicePort',
        'FinderPort',
        'BusPort',
    ];

    public function __construct(
        private ProjectClassScanner $scanner,
    ) {
    }

    /**
     * @api
     *
     * @param ?string $boundedContext Optional bounded context filter (e.g. "User" or "Shared").
     */
    #[MateTool(
        name: 'architecture-ports-adapters',
        title: 'Ports and Adapters Map',
        description: 'Maps Domain and Application port interfaces to their concrete Infrastructure adapter implementations and flags unimplemented ports.',
    )]
    public function map(?string $boundedContext = null): string
    {
        return ResponseEncoder::encode($this->buildMap($boundedContext));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildMap(?string $context = null): array
    {
        $allClasses = $this->scanner->scan();

        $concreteClasses = array_values(array_filter(
            $allClasses,
            static fn (\ReflectionClass $c): bool => !$c->isInterface() && !$c->isAbstract() && !$c->isTrait(),
        ));

        $ports = [];
        $unimplemented = [];

        foreach ($allClasses as $class) {
            if (!$class->isInterface()) {
                continue;
            }

            $layer = $this->scanner->layer($class->getName());
            $stereotype = $this->scanner->stereotype($class);

            if (!\in_array($stereotype, self::PORT_STEREOTYPES, true) && !\in_array($layer, ['Domain', 'Application'], true)) {
                continue;
            }

            // Skip marker interfaces such as Command, Query, AsyncCommand, and DomainEvent.
            if ([] === $class->getMethods()) {
                continue;
            }

            $ctx = $this->scanner->boundedContext($class->getName());
            if (null !== $context && 0 !== strcasecmp($ctx, $context)) {
                continue;
            }

            $adapters = [];
            foreach ($concreteClasses as $candidate) {
                if (!$candidate->implementsInterface($class->getName())) {
                    continue;
                }

                $adapters[] = [
                    'class' => $candidate->getName(),
                    'short_name' => $candidate->getShortName(),
                    'context' => $this->scanner->boundedContext($candidate->getName()),
                    'layer' => $this->scanner->layer($candidate->getName()) ?? 'Other',
                    'file' => $this->scanner->relativeFilePath($candidate),
                ];
            }

            if ([] === $adapters) {
                $unimplemented[] = $class->getName();
            }

            $ports[] = [
                'port' => $class->getName(),
                'short_name' => $class->getShortName(),
                'context' => $ctx,
                'layer' => $layer ?? 'Other',
                'stereotype' => $stereotype,
                'methods' => array_map(
                    static fn (\ReflectionMethod $m): string => $m->getName(),
                    $class->getMethods(\ReflectionMethod::IS_PUBLIC),
                ),
                'adapters' => $adapters,
                'file' => $this->scanner->relativeFilePath($class),
            ];
        }

        return [
            'summary' => [
                'port_count' => \count($ports),
                'unimplemented_port_count' => \count($unimplemented),
            ],
            'ports' => $ports,
            'unimplemented_ports' => $unimplemented,
        ];
    }
}
