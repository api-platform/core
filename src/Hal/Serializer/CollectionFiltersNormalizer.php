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

namespace ApiPlatform\Hal\Serializer;

use ApiPlatform\Metadata\FilterInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Util\IriHelper;
use ApiPlatform\Metadata\Util\SearchVariablesTrait;
use ApiPlatform\State\Util\StateOptionsTrait;
use Psr\Container\ContainerInterface;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class CollectionFiltersNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use SearchVariablesTrait;
    use StateOptionsTrait;

    public function __construct(
        private readonly NormalizerInterface $collectionNormalizer,
        private readonly ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory,
        private readonly ResourceClassResolverInterface $resourceClassResolver,
        private readonly ?ContainerInterface $filterLocator = null,
    ) {
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $this->collectionNormalizer->supportsNormalization($data, $format, $context);
    }

    public function getSupportedTypes(?string $format): array
    {
        return $this->collectionNormalizer->getSupportedTypes($format);
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        if (($context[AbstractObjectNormalizer::PRESERVE_EMPTY_OBJECTS] ?? false) && $data instanceof \ArrayObject && !\count($data)) {
            return $data;
        }

        $normalizedData = $this->collectionNormalizer->normalize($data, $format, $context);
        if (!\is_array($normalizedData) || !isset($context['resource_class']) || isset($context['api_sub_level'])) {
            return $normalizedData;
        }

        $resourceClass = $this->resourceClassResolver->getResourceClass($data, $context['resource_class']);
        $operation = $context['operation'] ?? $this->resourceMetadataCollectionFactory->create($resourceClass)->getOperation($context['operation_name'] ?? null);

        $parameters = $operation->getParameters();
        $resourceFilters = $operation->getFilters();
        if (!$resourceFilters && !$parameters) {
            return $normalizedData;
        }

        $requestParts = parse_url($context['uri'] ?? $context['request_uri'] ?? '');
        if (!\is_array($requestParts)) {
            return $normalizedData;
        }

        $currentFilters = [];
        foreach ($resourceFilters ?? [] as $filterId) {
            if ($filter = $this->getFilter($filterId)) {
                $currentFilters[] = $filter;
            }
        }

        $keys = [];
        foreach ($this->getSearchVariables($operation, $this->getStateOptionsClass($operation, $resourceClass), $currentFilters, $parameters, $this->getFilter(...)) as $variable) {
            $keys[] = $variable['variable'];
        }

        if ($keys) {
            $baseUrl = IriHelper::createIri($requestParts + ['path' => ''], [], urlGenerationStrategy: $operation->getUrlGenerationStrategy());
            $normalizedData['_links']['search'] = [
                'href' => \sprintf('%s{?%s}', $baseUrl, implode(',', $keys)),
                'templated' => true,
            ];
        }

        return $normalizedData;
    }

    public function setNormalizer(NormalizerInterface $normalizer): void
    {
        if ($this->collectionNormalizer instanceof NormalizerAwareInterface) {
            $this->collectionNormalizer->setNormalizer($normalizer);
        }
    }

    private function getFilter(string $filterId): ?FilterInterface
    {
        if ($this->filterLocator?->has($filterId)) {
            return $this->filterLocator->get($filterId);
        }

        return null;
    }
}
