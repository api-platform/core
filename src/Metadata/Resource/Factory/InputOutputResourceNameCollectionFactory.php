<?php

/*
 * This file is part of the API Platform project.
 *
 * (c) Kévin Dunglas <dunglas@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ApiPlatform\Metadata\Resource\Factory;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\Extractor\ResourceExtractorInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Metadata;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use Symfony\Component\Serializer\Attribute\DiscriminatorMap;

/**
 * Collects the classes declared as input or output of a resource or of one of its HTTP operations.
 *
 * This factory reads raw declarations only: it must not use the resource class resolver nor the
 * resource metadata collection factory, as these rely on the name collection it builds.
 *
 * @internal
 */
final class InputOutputResourceNameCollectionFactory implements ResourceNameCollectionFactoryInterface
{
    private const LEGACY_DISCRIMINATOR_MAP = 'Symfony\Component\Serializer\Annotation\DiscriminatorMap';

    /**
     * @param iterable<ResourceExtractorInterface> $extractors
     */
    public function __construct(
        private readonly ResourceNameCollectionFactoryInterface $decorated,
        private readonly iterable $extractors = [],
    ) {
    }

    public function create(): ResourceNameCollection
    {
        $declared = [];
        foreach ($this->decorated->create() as $resourceClass) {
            $declared[$resourceClass] = true;
        }

        $extracted = $this->indexExtractedResources();
        $shortNames = [];
        $declarations = [];
        foreach ($declared as $resourceClass => $_) {
            $declarations[$resourceClass] = $this->getDeclarations($resourceClass, $extracted[$resourceClass] ?? []);
            $explicitShortNames = false;
            foreach ($declarations[$resourceClass] as $declaration) {
                if (null !== $declaration['shortName']) {
                    $shortNames[$declaration['shortName']] ??= $resourceClass;
                    $explicitShortNames = true;
                }
            }

            if (!$explicitShortNames) {
                $shortNames[$this->getReflectionShortName($resourceClass)] ??= $resourceClass;
            }
        }

        $collected = [];
        foreach ($declarations as $resourceClass => $resourceDeclarations) {
            foreach ($resourceDeclarations as $declaration) {
                foreach ($declaration['references'] as $reference) {
                    $class = $reference['class'];
                    if (isset($declared[$class]) || !$this->exists($class)) {
                        continue;
                    }

                    $reflectionClass = new \ReflectionClass($class);
                    if ($reflectionClass->isInternal() || $reflectionClass->isInterface()) {
                        continue;
                    }

                    if (!$this->isCollectable($reflectionClass)) {
                        throw new RuntimeException(\sprintf('The class "%s" declared as input or output of "%s" must be a concrete class or carry a discriminator map.', $class, $resourceClass));
                    }

                    $shortName = $reference['name'] ?? $reflectionClass->getShortName();
                    if (isset($shortNames[$shortName]) && $shortNames[$shortName] !== $class) {
                        throw new RuntimeException(\sprintf('Two resources share the short name "%s": "%s" and "%s".', $shortName, $shortNames[$shortName], $class));
                    }

                    $shortNames[$shortName] = $class;
                    $collected[$class] = $shortName;
                }
            }
        }

        return new ResourceNameCollection([...array_keys($declared), ...array_keys($collected)], $collected);
    }

    /**
     * @return array<class-string, list<array<string, mixed>|ApiResource>>
     */
    private function indexExtractedResources(): array
    {
        $index = [];
        foreach ($this->extractors as $extractor) {
            foreach ($extractor->getResources() as $class => $resources) {
                if ($resources instanceof ApiResource) {
                    if (null !== ($resourceClass = $resources->getClass())) {
                        $index[$resourceClass][] = $resources;
                    }

                    continue;
                }

                foreach ($resources as $resource) {
                    $index[$class][] = $resource;
                }
            }
        }

        return $index;
    }

    /**
     * @param list<array<string, mixed>|ApiResource> $extracted
     *
     * @return list<array{shortName: ?string, references: list<array{class: string, name: ?string}>}>
     */
    private function getDeclarations(string $resourceClass, array $extracted): array
    {
        $declarations = [];
        if (!class_exists($resourceClass) && !interface_exists($resourceClass)) {
            return $declarations;
        }

        $reflectionClass = new \ReflectionClass($resourceClass);
        foreach ($reflectionClass->getAttributes(ApiResource::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $declarations[] = $this->fromMetadata($attribute->newInstance());
        }

        foreach ($reflectionClass->getAttributes(HttpOperation::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $declarations[] = $this->fromMetadata($attribute->newInstance());
        }

        if ($reflectionClass->hasMethod('apiResource') && ($method = $reflectionClass->getMethod('apiResource'))->isPublic() && $method->isStatic()) {
            $resources = $resourceClass::apiResource();
            foreach (\is_array($resources) ? $resources : [$resources] as $resource) {
                if ($resource instanceof ApiResource || $resource instanceof HttpOperation) {
                    $declarations[] = $this->fromMetadata($resource);
                }
            }
        }

        foreach ($extracted as $resource) {
            $declarations[] = $resource instanceof ApiResource ? $this->fromMetadata($resource) : $this->fromArray($resource);
        }

        return $declarations;
    }

    /**
     * @return array{shortName: ?string, references: list<array{class: string, name: ?string}>}
     */
    private function fromMetadata(Metadata $metadata): array
    {
        $references = [];
        $this->addReferences($references, $metadata->getInput());
        $this->addReferences($references, $metadata->getOutput());

        if ($metadata instanceof ApiResource) {
            foreach ($metadata->getOperations() ?? [] as $operation) {
                $this->addReferences($references, $operation->getInput());
                $this->addReferences($references, $operation->getOutput());
            }
        }

        return ['shortName' => $metadata->getShortName(), 'references' => $references];
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array{shortName: ?string, references: list<array{class: string, name: ?string}>}
     */
    private function fromArray(array $resource): array
    {
        $references = [];
        $this->addReferences($references, $resource['input'] ?? null);
        $this->addReferences($references, $resource['output'] ?? null);

        foreach ($resource['operations'] ?? [] as $operation) {
            $this->addReferences($references, $operation['input'] ?? null);
            $this->addReferences($references, $operation['output'] ?? null);
        }

        return ['shortName' => $resource['shortName'] ?? null, 'references' => $references];
    }

    /**
     * @param list<array{class: string, name: ?string}> $references
     */
    private function addReferences(array &$references, mixed $value): void
    {
        if (\is_string($value)) {
            $references[] = ['class' => $value, 'name' => null];

            return;
        }

        if (\is_array($value) && \is_string($value['class'] ?? null)) {
            $references[] = ['class' => $value['class'], 'name' => \is_string($value['name'] ?? null) ? $value['name'] : null];
        }
    }

    private function exists(string $class): bool
    {
        return class_exists($class) || interface_exists($class) || trait_exists($class);
    }

    private function isCollectable(\ReflectionClass $reflectionClass): bool
    {
        if ($reflectionClass->isTrait() || $reflectionClass->isEnum()) {
            return false;
        }

        if (!$reflectionClass->isAbstract()) {
            return true;
        }

        return [] !== $reflectionClass->getAttributes(DiscriminatorMap::class)
            || (class_exists(self::LEGACY_DISCRIMINATOR_MAP) && [] !== $reflectionClass->getAttributes(self::LEGACY_DISCRIMINATOR_MAP));
    }

    private function getReflectionShortName(string $class): string
    {
        return (false !== $pos = strrpos($class, '\\')) ? substr($class, $pos + 1) : $class;
    }
}
