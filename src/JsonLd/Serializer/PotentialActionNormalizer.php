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

namespace ApiPlatform\JsonLd\Serializer;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\IdentifiersExtractorInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceAccessCheckerInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Serializer\PotentialActionResolver;
use Symfony\Component\Serializer\Exception\LogicException;
use Symfony\Component\Serializer\Mapping\ClassDiscriminatorResolverInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerAwareInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Advertises the operations declaring a "potentialAction" as schema.org potential actions.
 *
 * @see https://schema.org/docs/actions.html
 */
final class PotentialActionNormalizer implements NormalizerInterface, DenormalizerInterface, NormalizerAwareInterface, SerializerAwareInterface, ResetInterface
{
    public const JSONLD_CONTEXT = [
        '@id' => 'https://schema.org/potentialAction',
        '@context' => ['@vocab' => 'https://schema.org/', 'schema' => 'https://schema.org/'],
    ];

    private const DEFAULT_TYPES = [
        'POST' => 'CreateAction',
        'PUT' => 'ReplaceAction',
        'PATCH' => 'UpdateAction',
        'DELETE' => 'DeleteAction',
    ];

    public const COLLECTION_MEMBER_CONTEXT_KEY = 'potential_action_collection_member';

    private readonly PotentialActionResolver $resolver;

    public function __construct(
        private readonly NormalizerInterface $decorated,
        ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory,
        PropertyNameCollectionFactoryInterface $propertyNameCollectionFactory,
        PropertyMetadataFactoryInterface $propertyMetadataFactory,
        IdentifiersExtractorInterface $identifiersExtractor,
        UrlGeneratorInterface $urlGenerator,
        private readonly ?ClassDiscriminatorResolverInterface $classDiscriminatorResolver = null,
        private readonly ?NameConverterInterface $nameConverter = null,
        ?ResourceAccessCheckerInterface $resourceAccessChecker = null,
    ) {
        $this->resolver = new PotentialActionResolver($resourceMetadataCollectionFactory, $propertyNameCollectionFactory, $propertyMetadataFactory, $identifiersExtractor, $urlGenerator, $resourceAccessChecker);
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $isCollectionMember = $context[self::COLLECTION_MEMBER_CONTEXT_KEY] ?? false;
        unset($context[self::COLLECTION_MEMBER_CONTEXT_KEY]);

        $delegatedContext = $context;
        if (($context['operation'] ?? null) instanceof CollectionOperationInterface && !isset($context['api_sub_level']) && !isset($context['api_collection_sub_level'])) {
            $delegatedContext[self::COLLECTION_MEMBER_CONTEXT_KEY] = true;
        }

        $normalizedData = $this->decorated->normalize($data, $format, $delegatedContext);

        $operation = $isCollectionMember ? ($context['root_operation'] ?? null) : ($context['operation'] ?? null);
        if (!\is_array($normalizedData) || !$operation instanceof HttpOperation || 'GET' !== $operation->getMethod() || (!$isCollectionMember && (isset($context['api_sub_level']) || isset($context['api_collection_sub_level'])))) {
            return $normalizedData;
        }

        if (null === $resourceClass = $operation->getClass()) {
            return $normalizedData;
        }

        $isCollection = !$isCollectionMember && $operation instanceof CollectionOperationInterface;

        if (!$isCollection && !\is_object($data)) {
            return $normalizedData;
        }

        $item = $isCollection ? null : $data;
        $actions = [];
        foreach ($this->resolver->resolve($operation, $resourceClass, $isCollection, $item, $context) as $resolved) {
            if (!$resolved->granted) {
                $actions[] = $this->getDeniedAction($resolved->operation, $resolved->potentialAction);

                continue;
            }

            $target = $this->getTarget($resolved->operation, $resolved->url, null !== $resolved->inputClass, $format);
            foreach ($this->getActions($resolved->operation, $resolved->potentialAction, $target, $resolved->inputClass, $resourceClass) as $action) {
                $actions[] = $action;
            }
        }

        if ($actions) {
            $normalizedData['potentialAction'] = $actions;
        }

        return $normalizedData;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $this->decorated->supportsNormalization($data, $format, $context);
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        if (!$this->decorated instanceof DenormalizerInterface) {
            throw new LogicException(\sprintf('The decorated normalizer must implement "%s".', DenormalizerInterface::class));
        }

        return $this->decorated->denormalize($data, $type, $format, $context);
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $this->decorated instanceof DenormalizerInterface && $this->decorated->supportsDenormalization($data, $type, $format, $context);
    }

    public function getSupportedTypes(?string $format): array
    {
        return $this->decorated->getSupportedTypes($format);
    }

    public function setNormalizer(NormalizerInterface $normalizer): void
    {
        if ($this->decorated instanceof NormalizerAwareInterface) {
            $this->decorated->setNormalizer($normalizer);
        }
    }

    public function setSerializer(SerializerInterface $serializer): void
    {
        if ($this->decorated instanceof SerializerAwareInterface) {
            $this->decorated->setSerializer($serializer);
        }
    }

    public function reset(): void
    {
        if ($this->decorated instanceof ResetInterface) {
            $this->decorated->reset();
        }
    }

    private function getTarget(HttpOperation $operation, string $url, bool $hasInput, ?string $format): array
    {
        $target = ['@type' => 'EntryPoint', 'urlTemplate' => $url, 'httpMethod' => $operation->getMethod()];
        if ($hasInput && $encodingType = $this->getMimeTypes($operation->getInputFormats())) {
            $target['encodingType'] = $encodingType;
        }
        $negotiatedMimeTypes = null !== $format ? (array) ($operation->getOutputFormats()[$format] ?? []) : [];
        if ($negotiatedMimeTypes) {
            $target['contentType'] = reset($negotiatedMimeTypes);
        } elseif ($contentType = $this->getMimeTypes($operation->getOutputFormats())) {
            $target['contentType'] = $contentType;
        }

        return $target;
    }

    /**
     * @param array<string, mixed>|bool|string $potentialAction
     *
     * @return list<array<string, mixed>>
     */
    private function getActions(HttpOperation $operation, bool|string|array $potentialAction, array $target, ?string $inputClass, string $resourceClass): array
    {
        if (true === $potentialAction && $inputClass) {
            $mapping = $this->classDiscriminatorResolver?->getMappingForClass($inputClass);

            if ('@type' === $mapping?->getTypeProperty()) {
                $actions = [];
                foreach ($mapping->getTypesMapping() as $type => $class) {
                    $actions[] = ['@type' => $type, 'target' => $target] + $this->getInputAnnotations($class, $operation);
                }

                return $actions;
            }
        }

        $extra = \is_array($potentialAction) ? $potentialAction : [];
        unset($extra['whenDenied']);
        $type = \is_string($potentialAction) ? $potentialAction : ($extra['@type'] ?? self::DEFAULT_TYPES[$operation->getMethod()] ?? 'Action');
        $action = ['@type' => $type, 'target' => $target] + $extra;

        if (null === $inputClass) {
            return [$action];
        }

        $annotations = $this->getInputAnnotations($inputClass, $operation);
        if ($inputClass !== $resourceClass) {
            return [$action + $annotations];
        }

        $property = match ($operation->getMethod()) {
            'POST' => 'result',
            'PUT' => 'object',
            default => null,
        };

        if (null === $property) {
            return [$action];
        }

        $node = [];
        if ($types = $operation->getTypes()) {
            $node['@type'] = reset($types);
        }
        $node += $annotations;

        return [$node ? $action + [$property => $node] : $action];
    }

    /**
     * @param array<string, mixed> $potentialAction
     *
     * @return array<string, mixed>
     */
    private function getDeniedAction(HttpOperation $operation, array $potentialAction): array
    {
        $extra = $potentialAction;
        unset($extra['whenDenied'], $extra['description']);
        $action = ['@type' => $extra['@type'] ?? self::DEFAULT_TYPES[$operation->getMethod()] ?? 'Action'] + $extra;

        if (null !== $message = $operation->getSecurityMessage()) {
            $action['description'] = $message;
        }

        return $action;
    }

    /**
     * @return array<string, string>
     */
    private function getInputAnnotations(string $class, HttpOperation $operation): array
    {
        if ('PATCH' === $operation->getMethod()) {
            return [];
        }

        $annotations = [];
        foreach ($this->resolver->getInputProperties($class, $operation) as $property => $propertyMetadata) {
            if ($propertyMetadata->isRequired() && false !== $propertyMetadata->isWritable()) {
                $annotations[($this->nameConverter?->normalize($property, $class, ItemNormalizer::FORMAT) ?? $property).'-input'] = 'required';
            }
        }

        return $annotations;
    }

    /**
     * @param array<string, string|list<string>>|null $formats
     *
     * @return string|list<string>|null
     */
    private function getMimeTypes(?array $formats): string|array|null
    {
        $mimeTypes = PotentialActionResolver::getMimeTypes($formats);

        return match (\count($mimeTypes)) {
            0 => null,
            1 => $mimeTypes[0],
            default => $mimeTypes,
        };
    }
}
