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

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Serializer\PotentialActionResolver;
use ApiPlatform\Serializer\ResolvedPotentialAction;
use Symfony\Component\Serializer\Exception\LogicException;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerAwareInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\WrappingTypeInterface;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Adds the HAL-FORMS "_templates" to the operations declaring a "potentialAction".
 *
 * @see https://rwcbook.github.io/hal-forms/
 */
final class HalFormsTemplatesNormalizer implements NormalizerInterface, DenormalizerInterface, NormalizerAwareInterface, SerializerAwareInterface, ResetInterface
{
    public const COLLECTION_MEMBER_CONTEXT_KEY = 'hal_forms_collection_member';

    public function __construct(
        private readonly NormalizerInterface $decorated,
        private readonly PotentialActionResolver $resolver,
        private readonly ?NameConverterInterface $nameConverter = null,
    ) {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $isCollectionMember = $context[self::COLLECTION_MEMBER_CONTEXT_KEY] ?? false;
        unset($context[self::COLLECTION_MEMBER_CONTEXT_KEY]);

        $delegatedContext = $context;
        if (ItemNormalizer::HALFORMS_FORMAT === $format && ($context['operation'] ?? null) instanceof CollectionOperationInterface && !isset($context['api_sub_level'])) {
            $delegatedContext[self::COLLECTION_MEMBER_CONTEXT_KEY] = true;
        }

        $normalizedData = $this->decorated->normalize($data, $format, $delegatedContext);

        if (ItemNormalizer::HALFORMS_FORMAT !== $format || !\is_array($normalizedData) || (!$isCollectionMember && isset($context['api_sub_level']))) {
            return $normalizedData;
        }

        $operation = $isCollectionMember ? ($context['root_operation'] ?? null) : ($context['operation'] ?? null);
        $isCollection = !$isCollectionMember && $operation instanceof CollectionOperationInterface;

        if (!$operation instanceof HttpOperation || 'GET' !== $operation->getMethod() || null === $resourceClass = $operation->getClass()) {
            return $normalizedData;
        }

        if (!$isCollection && !\is_object($data)) {
            return $normalizedData;
        }

        $selfPath = $this->getPath($normalizedData['_links']['self']['href'] ?? null);
        $templates = [];
        foreach ($this->resolver->resolve($operation, $resourceClass, $isCollection, $isCollection ? null : $data, $context) as $resolved) {
            if (!$resolved->granted) {
                continue;
            }

            $key = $this->getKey($resolved);
            if (isset($templates[$key])) {
                $key = $resolved->operation->getName();
            }

            $templates[$key] = $this->getTemplate($resolved, $selfPath);
        }

        if ($templates) {
            $normalizedData['_templates'] = $templates;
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

    private function getKey(ResolvedPotentialAction $resolved): string
    {
        $potentialAction = $resolved->potentialAction;

        if (\is_string($potentialAction)) {
            return $potentialAction;
        }

        if (\is_array($potentialAction) && isset($potentialAction['@type']) && \is_string($potentialAction['@type'])) {
            return $potentialAction['@type'];
        }

        return strtolower($resolved->operation->getMethod());
    }

    /**
     * @return array<string, mixed>
     */
    private function getTemplate(ResolvedPotentialAction $resolved, ?string $selfPath): array
    {
        $operation = $resolved->operation;
        $template = ['method' => $operation->getMethod()];

        if ($selfPath !== $this->getPath($resolved->url)) {
            $template['target'] = $resolved->url;
        }

        if (null !== $resolved->inputClass && $mimeTypes = PotentialActionResolver::getMimeTypes($operation->getInputFormats())) {
            $template['contentType'] = \in_array('application/json', $mimeTypes, true) ? 'application/json' : $mimeTypes[0];
        }

        if (\is_array($resolved->potentialAction)) {
            if (isset($resolved->potentialAction['name']) && \is_string($resolved->potentialAction['name'])) {
                $template['title'] = $resolved->potentialAction['name'];
            } elseif (isset($resolved->potentialAction['description']) && \is_string($resolved->potentialAction['description'])) {
                $template['title'] = $resolved->potentialAction['description'];
            }
        }

        if (null === $resolved->inputClass) {
            return $template;
        }

        $properties = [];
        foreach ($this->resolver->getInputProperties($resolved->inputClass, $operation) as $name => $propertyMetadata) {
            if (false === $propertyMetadata->isWritable()) {
                continue;
            }

            $property = ['name' => $this->nameConverter?->normalize((string) $name, $resolved->inputClass, ItemNormalizer::FORMAT) ?? (string) $name];
            if ('PATCH' !== $operation->getMethod() && true === $propertyMetadata->isRequired()) {
                $property['required'] = true;
            }
            if (null !== $type = $this->getInputType($propertyMetadata)) {
                $property['type'] = $type;
            }
            $properties[] = $property;
        }

        if ($properties) {
            $template['properties'] = $properties;
        }

        return $template;
    }

    private function getInputType(ApiProperty $propertyMetadata): ?string
    {
        $type = $propertyMetadata->getNativeType();
        while ($type instanceof WrappingTypeInterface) {
            $type = $type->getWrappedType();
        }

        if (!$type instanceof BuiltinType) {
            return null;
        }

        return match ($type->getTypeIdentifier()) {
            TypeIdentifier::INT, TypeIdentifier::FLOAT => 'number',
            TypeIdentifier::BOOL, TypeIdentifier::TRUE, TypeIdentifier::FALSE => 'checkbox',
            default => null,
        };
    }

    private function getPath(?string $url): ?string
    {
        if (null === $url) {
            return null;
        }

        $queryPosition = strpos($url, '?');

        return false === $queryPosition ? $url : substr($url, 0, $queryPosition);
    }
}
