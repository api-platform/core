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

namespace ApiPlatform\JsonApi\Serializer;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Exception\BadRequestException;
use ApiPlatform\Metadata\Exception\ConflictException;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use ApiPlatform\Serializer\AbstractItemNormalizer;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;

/**
 * Shared support gates and denormalization logic for the JSON:API item (de)normalizer.
 *
 * @author Kévin Dunglas <dunglas@gmail.com>
 *
 * @internal
 */
trait ItemNormalizerTrait
{
    private const BLANK_NODE_FORMAT = 'json';

    public function getSupportedTypes(?string $format): array
    {
        return self::FORMAT === $format ? parent::getSupportedTypes($format) : [];
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return self::FORMAT === $format && parent::supportsDenormalization($data, $type, $format, $context);
    }

    /**
     * @throws NotNormalizableValueException
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        // When re-entering for input DTO denormalization, data has already been
        // unwrapped from the JSON:API structure by the first pass. Skip extraction.
        if (isset($context['api_platform_input'])) {
            return parent::denormalize($data, $type, $format, $context);
        }

        $operation = $context['operation'] ?? null;
        $this->assertValidRequestDocument($data, $operation, $type, $context);

        $isPostOperation = $operation instanceof HttpOperation && 'POST' === $operation->getMethod();
        if (!$isPostOperation && $operation instanceof HttpOperation && \is_object($context[AbstractItemNormalizer::OBJECT_TO_POPULATE] ?? null)) {
            if (isset($data['data']['id'])) {
                $this->assertIdMatchesEndpoint((string) $data['data']['id'], $context[AbstractItemNormalizer::OBJECT_TO_POPULATE], $operation, $type, $context);
            }
        }
        $allowClientGeneratedId = true === ($context[ItemNormalizer::ALLOW_CLIENT_GENERATED_ID] ?? $this->defaultContext[ItemNormalizer::ALLOW_CLIENT_GENERATED_ID] ?? false);

        // Avoid issues with proxies if we populated the object
        if (!isset($context[AbstractItemNormalizer::OBJECT_TO_POPULATE]) && isset($data['data']['id'])) {
            if ($isPostOperation) {
                if (!$allowClientGeneratedId) {
                    throw new NotNormalizableValueException(\sprintf('Client-generated IDs are not allowed on this operation. Set the "%s" denormalization context flag (or the bundle "allow_client_generated_id" configuration) to enable it.', ItemNormalizer::ALLOW_CLIENT_GENERATED_ID));
                }
            // Fall through: client id is merged into the denormalized payload below.
            } elseif (true !== ($context['api_allow_update'] ?? true)) {
                throw new NotNormalizableValueException('Update is not allowed for this operation.');
            } else {
                $this->assertValidId($data['data']['id'], 'The type of the "data.id" attribute', 'data.id');
                $context += ['fetch_data' => false];
                if ($this->useIriAsId) {
                    $context[AbstractItemNormalizer::OBJECT_TO_POPULATE] = $this->iriConverter->getResourceFromIri($data['data']['id'], $context);
                } elseif ($operation instanceof HttpOperation) {
                    $iri = $this->reconstructIri($type, (string) $data['data']['id'], $operation);
                    $context[AbstractItemNormalizer::OBJECT_TO_POPULATE] = $this->iriConverter->getResourceFromIri($iri, $context);
                }
            }
        }

        $dataToDenormalize = $data['data']['attributes'] ?? [];
        foreach ($data['data']['relationships'] ?? [] as $name => $relationship) {
            $dataToDenormalize[$name] = \is_array($relationship) && \array_key_exists('data', $relationship) ? $relationship['data'] : $relationship;
        }

        // Surface the client-generated id so the entity setter receives it.
        if ($isPostOperation && $allowClientGeneratedId && isset($data['data']['id'])) {
            $dataToDenormalize[$this->nameConverter?->normalize('id', $type, self::FORMAT) ?? 'id'] = $data['data']['id'];
        }

        return parent::denormalize($dataToDenormalize, $type, $format, $context);
    }

    private function assertValidRequestDocument(mixed $data, mixed $operation, string $resourceClass, array $context): void
    {
        if (!\is_array($data) || !isset($data['data']) || !$this->isJsonObject($data['data'])) {
            throw new BadRequestException('The request document must be an object with a "data" member holding a resource object.');
        }

        foreach (['attributes', 'relationships'] as $member) {
            if (\array_key_exists($member, $data['data']) && !$this->isJsonObject($data['data'][$member])) {
                throw new BadRequestException(\sprintf('The "%s" member of the resource object must be an object.', $member));
            }
        }

        if (true !== ($context[ItemNormalizer::STRICT_RESOURCE_TYPE] ?? $this->defaultContext[ItemNormalizer::STRICT_RESOURCE_TYPE] ?? false)) {
            return;
        }

        if (!isset($data['data']['type']) || !\is_string($data['data']['type'])) {
            throw new BadRequestException('The resource object must have a "type" member.');
        }

        if (!$operation instanceof HttpOperation) {
            return;
        }

        $acceptedTypes = array_filter([$operation->getShortName(), $this->getResourceShortName($resourceClass)]);
        if (!\in_array($data['data']['type'], $acceptedTypes, true)) {
            throw new ConflictException(\sprintf('The resource object type "%s" does not match the type of this endpoint, expected one of "%s".', $data['data']['type'], implode('", "', array_unique($acceptedTypes))));
        }
    }

    private function assertIdMatchesEndpoint(string $id, object $object, HttpOperation $operation, string $resourceClass, array $context): void
    {
        if ($this->useIriAsId) {
            $requested = $id;
            $actual = $this->iriConverter->getIriFromResource($object);
            if (parse_url($requested, \PHP_URL_PATH) !== parse_url($actual, \PHP_URL_PATH)) {
                // The document read on an alternate URI template has the IRI of this template
                $actual = $this->iriConverter->getIriFromResource($object, UrlGeneratorInterface::ABS_PATH, $operation, ['uri_variables' => $context['uri_variables'] ?? []]);
            }
        } elseif (\count($operation->getUriVariables() ?? []) > 1) {
            return;
        } else {
            $requested = $this->reconstructIri($resourceClass, $id, $operation);
            $actual = $this->iriConverter->getIriFromResource($object, UrlGeneratorInterface::ABS_PATH, $operation);
        }

        if (parse_url($requested, \PHP_URL_PATH) !== parse_url($actual, \PHP_URL_PATH)) {
            throw new ConflictException(\sprintf('The resource object id "%s" does not match the id of this endpoint.', $id));
        }
    }

    private function getResourceShortName(string $resourceClass): string
    {
        if ($this->resourceClassResolver->isResourceClass($resourceClass)) {
            $resourceMetadata = $this->resourceMetadataCollectionFactory->create($resourceClass);

            return $resourceMetadata->getOperation()->getShortName();
        }

        return (new \ReflectionClass($resourceClass))->getShortName();
    }

    private function assertValidId(mixed $id, string $subject, ?string $path): void
    {
        if (!\is_string($id) && ($this->useIriAsId || !\is_int($id))) {
            throw NotNormalizableValueException::createForUnexpectedDataType(\sprintf('%s must be "string", "%s" given.', $subject, \gettype($id)), $id, ['string'], $path, true);
        }
    }

    private function isJsonObject(mixed $value): bool
    {
        return \is_array($value) && ([] === $value || !array_is_list($value));
    }

    protected function isAllowedAttribute(object|string $classOrObject, string $attribute, ?string $format = null, array $context = []): bool
    {
        return preg_match('/^\\w[-\\w_]*$/', $attribute) && parent::isAllowedAttribute($classOrObject, $attribute, $format, $context);
    }

    protected function setAttributeValue(object $object, string $attribute, mixed $value, ?string $format = null, array $context = []): void
    {
        parent::setAttributeValue($object, $attribute, \is_array($value) && \array_key_exists('data', $value) ? $value['data'] : $value, $format, $context);
    }

    /**
     * @see http://jsonapi.org/format/#document-resource-object-linkage
     *
     * @throws UnexpectedValueException
     */
    protected function denormalizeRelation(string $attributeName, ApiProperty $propertyMetadata, string $className, mixed $value, ?string $format, array $context): ?object
    {
        if ($this->isBlankNode($className)) {
            return parent::denormalizeRelation($attributeName, $propertyMetadata, $className, $value, self::BLANK_NODE_FORMAT, $context);
        }

        if (!\is_array($value) || !isset($value['id'], $value['type'])) {
            throw new UnexpectedValueException('Only resource linkage supported currently, see: http://jsonapi.org/format/#document-resource-object-linkage.');
        }

        $this->assertValidId($value['id'], \sprintf('The type of the "id" attribute of the "%s" relationship', $attributeName), $context['deserialization_path'] ?? null);

        $context += ['fetch_data' => true];
        if ($this->useIriAsId) {
            return $this->getResourceFromIri((string) $value['id'], $context, $className);
        }

        /** @var HttpOperation $getOperation */
        $getOperation = $this->resourceMetadataCollectionFactory->create($className)->getOperation(httpOperation: true);
        $iri = $this->reconstructIri($className, (string) $value['id'], $getOperation);

        return $this->getResourceFromIri($iri, $context, $className);
    }

    /**
     * Maps the id to the operation's single URI variable parameter and generates the IRI.
     * Composite identifiers on a single Link work naturally since the composite string
     * (e.g. "field1=val1;field2=val2") is passed as-is.
     */
    private function reconstructIri(string $resourceClass, string $id, HttpOperation $operation): string
    {
        $uriVariables = $operation->getUriVariables() ?? [];

        if (\count($uriVariables) > 1) {
            throw new UnexpectedValueException(\sprintf('JSON:API entity identifier mode requires operations with a single URI variable, operation "%s" has %d. Consider adding a NotExposed Get operation on the resource.', $operation->getName() ?? $operation->getUriTemplate(), \count($uriVariables)));
        }

        $parameterName = array_key_first($uriVariables) ?? 'id';

        return $this->iriConverter->getIriFromResource($resourceClass, UrlGeneratorInterface::ABS_PATH, $operation, ['uri_variables' => [$parameterName => $id]]);
    }
}
