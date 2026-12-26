<?php

declare(strict_types=1);

namespace Mate\Capability;

use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Problem\ProblemTypeInterface;
use App\Shared\Problem\ProblemTypeProviderInterface;
use Mate\Service\ProjectClassScanner;
use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\AI\Mate\Encoding\ResponseEncoder;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Catalogs RFC 9457 ProblemTypes, providers, resolvers, and domain exceptions.
 */
final readonly class ProblemCatalogTool
{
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
        name: 'architecture-problems',
        title: 'RFC 9457 Problem Catalog',
        description: 'Lists RFC 9457 ProblemType enums, ProblemTypeProviders, ProblemResolvers (with priorities), and Domain exceptions.',
    )]
    public function catalog(?string $boundedContext = null): string
    {
        return ResponseEncoder::encode($this->buildCatalog($boundedContext));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildCatalog(?string $context = null): array
    {
        $classes = $this->scanner->scan($context);

        $problemTypes = [];
        $providers = [];
        $resolvers = [];
        $domainExceptions = [];

        foreach ($classes as $class) {
            $ctx = $this->scanner->boundedContext($class->getName());

            if ($class->isEnum() && $class->implementsInterface(ProblemTypeInterface::class)) {
                /** @var class-string<\UnitEnum&ProblemTypeInterface> $enumClass */
                $enumClass = $class->getName();
                foreach ($enumClass::cases() as $case) {
                    $problemTypes[] = [
                        'context' => $ctx,
                        'enum' => $enumClass,
                        'case' => $case->name,
                        'code' => $case->code(),
                        'slug' => $case->slug(),
                        'status' => $case->status(),
                        'title' => $case->title(),
                        'description' => $case->description(),
                    ];
                }
            }

            if (!$class->isInterface() && !$class->isAbstract() && $class->implementsInterface(ProblemTypeProviderInterface::class)) {
                $providers[] = [
                    'context' => $ctx,
                    'class' => $class->getName(),
                    'short_name' => $class->getShortName(),
                    'file' => $this->scanner->relativeFilePath($class),
                ];
            }

            if (!$class->isInterface() && !$class->isAbstract() && $class->implementsInterface(ProblemResolverInterface::class)) {
                $priority = null;
                $taggedAttrs = $class->getAttributes(AsTaggedItem::class);
                if ([] !== $taggedAttrs) {
                    /** @var AsTaggedItem $instance */
                    $instance = $taggedAttrs[0]->newInstance();
                    $priority = $instance->priority;
                }

                $resolvers[] = [
                    'context' => $ctx,
                    'class' => $class->getName(),
                    'short_name' => $class->getShortName(),
                    'priority' => $priority,
                    'file' => $this->scanner->relativeFilePath($class),
                ];
            }

            if ('DomainException' === $this->scanner->stereotype($class) && !$class->isAbstract()) {
                $parentClass = $class->getParentClass();
                $domainExceptions[] = [
                    'context' => $ctx,
                    'class' => $class->getName(),
                    'short_name' => $class->getShortName(),
                    'parent' => false !== $parentClass ? $parentClass->getName() : null,
                    'file' => $this->scanner->relativeFilePath($class),
                ];
            }
        }

        usort($resolvers, static fn (array $a, array $b): int => ($b['priority'] ?? \PHP_INT_MIN) <=> ($a['priority'] ?? \PHP_INT_MIN));

        return [
            'summary' => [
                'problem_type_count' => \count($problemTypes),
                'provider_count' => \count($providers),
                'resolver_count' => \count($resolvers),
                'domain_exception_count' => \count($domainExceptions),
            ],
            'problem_types' => $problemTypes,
            'providers' => $providers,
            'resolvers' => $resolvers,
            'domain_exceptions' => $domainExceptions,
        ];
    }
}
