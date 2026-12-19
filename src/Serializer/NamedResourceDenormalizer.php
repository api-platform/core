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

use ApiPlatform\Metadata\ResourceAwareInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Denormalizes a resource identified by a name instead of a PHP class by delegating to a record created by the resource instantiator.
 *
 * @experimental
 */
final class NamedResourceDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    /** @var array<string, bool> */
    private array $localCache = [];

    public function __construct(private readonly ResourceClassResolverInterface $resourceClassResolver, private readonly ResourceInstantiatorInterface $resourceInstantiator)
    {
    }

    public function getSupportedTypes(?string $format): array
    {
        return ['*' => false];
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $this->localCache[$type] ??= !class_exists($type) && !interface_exists($type) && $this->resourceClassResolver->isResourceClass($type);
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        $record = $context[AbstractNormalizer::OBJECT_TO_POPULATE] ?? null;
        if (!$record instanceof ResourceAwareInterface || $record->getResource() !== $type) {
            $record = $this->resourceInstantiator->instantiate($type, $context);
        }

        return $this->denormalizer->denormalize($data, $record::class, $format, [AbstractNormalizer::OBJECT_TO_POPULATE => $record, 'resource_class' => $type] + $context);
    }
}
