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
use ApiPlatform\Metadata\Extractor\ResourceExtractorInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Metadata;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorFromClassMetadata;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorResolverInterface;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;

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
    private readonly ?ClassDiscriminatorResolverInterface $classDiscriminatorResolver;
    private readonly LoggerInterface $logger;

    /**
     * @param iterable<ResourceExtractorInterface> $extractors
     */
    public function __construct(
        private readonly ResourceNameCollectionFactoryInterface $decorated,
        private readonly iterable $extractors = [],
        ?ClassDiscriminatorResolverInterface $classDiscriminatorResolver = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->classDiscriminatorResolver = $classDiscriminatorResolver ?? (class_exists(AttributeLoader::class) ? new ClassDiscriminatorFromClassMetadata(new ClassMetadataFactory(new AttributeLoader())) : null);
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
            $usesReflectionShortName = [] === $declarations[$resourceClass];
            foreach ($declarations[$resourceClass] as $declaration) {
                foreach ($declaration['shortNames'] as $shortName) {
                    $shortNames[$shortName] ??= $resourceClass;
                }

                if (null === $declaration['shortName']) {
                    $usesReflectionShortName = true;
                }
            }

            if ($usesReflectionShortName) {
                $shortNames[$this->getReflectionShortName($resourceClass)] ??= $resourceClass;
            }
        }

        $collected = [];
        $rejected = [];
        foreach ($declarations as $resourceClass => $resourceDeclarations) {
            foreach ($resourceDeclarations as $declaration) {
                $references = $declaration['references'];
                while (null !== $reference = array_shift($references)) {
                    $class = $reference['class'];
                    if (isset($declared[$class]) || isset($collected[$class]) || isset($rejected[$class]) || !class_exists($class)) {
                        continue;
                    }

                    $reflectionClass = new \ReflectionClass($class);
                    if ($reflectionClass->isInternal() || $reflectionClass->isEnum()) {
                        continue;
                    }

                    $concreteClasses = [];
                    if ($reflectionClass->isAbstract()) {
                        if (null === $mapping = $this->classDiscriminatorResolver?->getMappingForClass($class)) {
                            trigger_deprecation('api-platform/core', '5.1', 'The abstract class "%s" declared as input or output of "%s" has no discriminator map, it is not collected as a resource. This will throw in 6.0: add a discriminator map listing its concrete classes or declare a concrete class.', $class, $resourceClass);
                            $rejected[$class] = true;
                            continue;
                        }

                        $concreteClasses = $mapping->getTypesMapping();
                    }

                    $shortName = $reference['name'] ?? $reflectionClass->getShortName();
                    if (isset($shortNames[$shortName]) && $shortNames[$shortName] !== $class) {
                        $collidingShortName = $shortName;
                        for ($suffix = 2; isset($shortNames[$shortName = $collidingShortName.$suffix]); ++$suffix) {
                        }

                        $this->logger->warning(\sprintf('The class "%s" declared as input or output of "%s" shares the short name "%s" with "%s", it is collected as "%s". Set a distinct "name" on the input/output declaration.', $class, $resourceClass, $collidingShortName, $shortNames[$collidingShortName], $shortName));
                    }

                    $shortNames[$shortName] = $class;
                    $collected[$class] = $shortName;

                    foreach ($concreteClasses as $concreteClass) {
                        $references[] = ['class' => $concreteClass, 'name' => null];
                    }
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
     * @return list<array{shortName: ?string, shortNames: list<string>, references: list<array{class: string, name: ?string}>}>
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
     * @return array{shortName: ?string, shortNames: list<string>, references: list<array{class: string, name: ?string}>}
     */
    private function fromMetadata(Metadata $metadata): array
    {
        $references = [];
        $shortNames = [];
        $this->addShortName($shortNames, $metadata->getShortName());
        $this->addReferences($references, $metadata->getInput());
        $this->addReferences($references, $metadata->getOutput());

        if ($metadata instanceof ApiResource) {
            foreach ($metadata->getOperations() ?? [] as $operation) {
                $this->addShortName($shortNames, $operation->getShortName());
                $this->addReferences($references, $operation->getInput());
                $this->addReferences($references, $operation->getOutput());
            }
        }

        return ['shortName' => $metadata->getShortName(), 'shortNames' => $shortNames, 'references' => $references];
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array{shortName: ?string, shortNames: list<string>, references: list<array{class: string, name: ?string}>}
     */
    private function fromArray(array $resource): array
    {
        $references = [];
        $shortNames = [];
        $this->addShortName($shortNames, $resource['shortName'] ?? null);
        $this->addReferences($references, $resource['input'] ?? null);
        $this->addReferences($references, $resource['output'] ?? null);

        foreach ($resource['operations'] ?? [] as $operation) {
            $this->addShortName($shortNames, $operation['shortName'] ?? null);
            $this->addReferences($references, $operation['input'] ?? null);
            $this->addReferences($references, $operation['output'] ?? null);
        }

        return ['shortName' => \is_string($resource['shortName'] ?? null) ? $resource['shortName'] : null, 'shortNames' => $shortNames, 'references' => $references];
    }

    /**
     * @param list<string> $shortNames
     */
    private function addShortName(array &$shortNames, mixed $shortName): void
    {
        if (\is_string($shortName)) {
            $shortNames[] = $shortName;
        }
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

    private function getReflectionShortName(string $class): string
    {
        return (false !== $pos = strrpos($class, '\\')) ? substr($class, $pos + 1) : $class;
    }
}
