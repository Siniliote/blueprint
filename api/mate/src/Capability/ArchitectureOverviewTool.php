<?php

declare(strict_types=1);

namespace Mate\Capability;

use Mate\Service\ProjectClassScanner;
use Symfony\AI\Mate\Attribute\MateResource;
use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\AI\Mate\Encoding\ResponseEncoder;

/**
 * Maps bounded contexts, shared kernel, layers, and DDD stereotypes across src/.
 */
final readonly class ArchitectureOverviewTool
{
    public function __construct(
        private ProjectClassScanner $scanner,
    ) {
    }

    /**
     * @api
     *
     * @param ?string $boundedContext Optional bounded context filter (e.g. "User" or "Shared").
     * @param ?string $layer          Optional layer filter (e.g. "Domain", "Application", "Infrastructure", "UserInterface").
     */
    #[MateTool(
        name: 'architecture-overview',
        title: 'Architecture Overview',
        description: 'Returns a structured map of bounded contexts, the Shared kernel, DDD layers, and stereotypes across src/.',
    )]
    public function overview(?string $boundedContext = null, ?string $layer = null): string
    {
        return ResponseEncoder::encode($this->buildOverview($boundedContext, $layer));
    }

    #[MateResource(
        uri: 'architecture://overview',
        name: 'architecture-overview',
        title: 'Project Architecture Overview',
        description: 'Structured map of bounded contexts, layers, and DDD stereotypes.',
        mimeType: 'application/json',
    )]
    public function resource(): string
    {
        return ResponseEncoder::encode($this->buildOverview());
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOverview(?string $context = null, ?string $layer = null): array
    {
        $classes = $this->scanner->scan($context, $layer);

        $contexts = [];
        $layerCounts = [];
        $stereotypeCounts = [];

        foreach ($classes as $class) {
            $ctx = $this->scanner->boundedContext($class->getName());
            $detectedLayer = $this->scanner->layer($class->getName()) ?? 'Other';
            $stereotype = $this->scanner->stereotype($class);

            $layerCounts[$detectedLayer] = ($layerCounts[$detectedLayer] ?? 0) + 1;
            $stereotypeCounts[$stereotype] = ($stereotypeCounts[$stereotype] ?? 0) + 1;

            $contexts[$ctx][$detectedLayer][$stereotype][] = [
                'class' => $class->getName(),
                'short_name' => $class->getShortName(),
                'kind' => $this->scanner->kind($class),
                'final' => $class->isFinal(),
                'readonly' => $class->isReadOnly(),
                'abstract' => $class->isAbstract(),
                'file' => $this->scanner->relativeFilePath($class),
            ];
        }

        ksort($contexts);
        ksort($layerCounts);
        ksort($stereotypeCounts);

        foreach ($contexts as $ctx => $layers) {
            ksort($layers);
            foreach ($layers as $layerName => $stereotypes) {
                ksort($stereotypes);
                $layers[$layerName] = $stereotypes;
            }
            $contexts[$ctx] = $layers;
        }

        $boundedContexts = array_values(array_filter(
            array_keys($contexts),
            static fn (string $name): bool => 'Shared' !== $name,
        ));

        return [
            'bounded_contexts' => $boundedContexts,
            'has_shared_kernel' => isset($contexts['Shared']),
            'summary' => [
                'total_classes' => \count($classes),
                'bounded_context_count' => \count($boundedContexts),
                'by_layer' => $layerCounts,
                'by_stereotype' => $stereotypeCounts,
            ],
            'contexts' => $contexts,
        ];
    }
}
