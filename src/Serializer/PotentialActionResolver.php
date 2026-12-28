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

namespace ApiPlatform\Serializer;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\IdentifiersExtractorInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceAccessCheckerInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;

/**
 * @internal
 */
final class PotentialActionResolver
{
    public function __construct(
        private readonly ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory,
        private readonly PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory,
        private readonly PropertyMetadataFactoryInterface $propertyMetadataFactory,
        private readonly IdentifiersExtractorInterface $identifiersExtractor,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ?ResourceAccessCheckerInterface $resourceAccessChecker = null,
    ) {
    }

    /**
     * @return list<ResolvedPotentialAction>
     */
    public function resolve(HttpOperation $operation, string $resourceClass, bool $isCollection, ?object $item, array $context): array
    {
        $resolved = [];
        foreach ($this->resourceMetadataCollectionFactory->create($resourceClass) as $resource) {
            foreach ($resource->getOperations() ?? [] as $actionOperation) {
                if (!$actionOperation instanceof HttpOperation || !$potentialAction = $actionOperation->getPotentialAction()) {
                    continue;
                }

                if (!$this->isEligible($actionOperation, $operation, $resourceClass, $isCollection)) {
                    continue;
                }

                $granted = $this->isGranted($actionOperation, $item, $context);
                if (!$granted && !(\is_array($potentialAction) && 'explain' === ($potentialAction['whenDenied'] ?? null))) {
                    continue;
                }

                $uriVariables = $isCollection ? ($context['uri_variables'] ?? []) : $this->identifiersExtractor->getIdentifiersFromItem($item, $actionOperation);
                $url = $this->urlGenerator->generate($actionOperation->getRouteName() ?? $actionOperation->getName(), $uriVariables, $actionOperation->getUrlGenerationStrategy() ?? UrlGeneratorInterface::ABS_PATH);
                $resolved[] = new ResolvedPotentialAction($actionOperation, $potentialAction, $this->getInputClass($actionOperation), $url, $granted);
            }
        }

        return $resolved;
    }

    /**
     * @return array<string, ApiProperty> indexed by property name
     */
    public function getInputProperties(string $class, HttpOperation $operation): array
    {
        $options = ($groups = $operation->getDenormalizationContext()['groups'] ?? null) ? ['serializer_groups' => (array) $groups] : [];

        $properties = [];
        foreach ($this->propertyNameCollectionFactory->create($class, $options) as $property) {
            $properties[$property] = $this->propertyMetadataFactory->create($class, $property, $options);
        }

        return $properties;
    }

    /**
     * @param array<string, string|list<string>>|null $formats
     *
     * @return list<string>
     */
    public static function getMimeTypes(?array $formats): array
    {
        $seen = [];
        $mimeTypes = [];
        foreach ($formats ?? [] as $formatMimeTypes) {
            foreach ((array) $formatMimeTypes as $mimeType) {
                if (!isset($seen[$mimeType])) {
                    $seen[$mimeType] = true;
                    $mimeTypes[] = $mimeType;
                }
            }
        }

        return $mimeTypes;
    }

    private function isEligible(HttpOperation $actionOperation, HttpOperation $operation, string $resourceClass, bool $isCollection): bool
    {
        $uriVariables = $actionOperation->getUriVariables() ?? [];

        if ($isCollection) {
            return array_keys($uriVariables) === array_keys($operation->getUriVariables() ?? []);
        }

        if (!$uriVariables) {
            return false;
        }

        foreach ($uriVariables as $link) {
            if ($link->getFromClass() !== $resourceClass) {
                return false;
            }
        }

        return true;
    }

    private function isGranted(HttpOperation $actionOperation, ?object $item, array $context): bool
    {
        if (null === $this->resourceAccessChecker || null === $security = ($actionOperation->getSecurity() ?? $actionOperation->getPolicy())) {
            return true;
        }

        return $this->resourceAccessChecker->isGranted($actionOperation->getClass(), $security, ['object' => $item, 'previous_object' => $item, 'request' => $context['request'] ?? null]);
    }

    private function getInputClass(HttpOperation $operation): ?string
    {
        if ('DELETE' === $operation->getMethod()) {
            return null;
        }

        $input = $operation->getInput();

        return null === $input ? $operation->getClass() : ($input['class'] ?? null);
    }
}
