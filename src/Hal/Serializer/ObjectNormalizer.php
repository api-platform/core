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

use ApiPlatform\Metadata\IriConverterInterface;
use Symfony\Component\Serializer\Exception\LogicException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Passes through to the decorated normalizer, and refuses denormalization as JSON HAL is read-only.
 */
final class ObjectNormalizer implements NormalizerInterface, DenormalizerInterface
{
    public const FORMAT = 'jsonhal';
    public const HALFORMS_FORMAT = 'halforms';

    public function __construct(private readonly NormalizerInterface $decorated, ?IriConverterInterface $iriConverter = null)
    {
        if (null !== $iriConverter) {
            trigger_deprecation('api-platform/core', '5.1', 'Passing an "%s" to "%s" is deprecated and has no effect, the argument will be removed in 6.0.', IriConverterInterface::class, self::class);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return \in_array($format, [self::FORMAT, self::HALFORMS_FORMAT], true) && $this->decorated->supportsNormalization($data, $format, $context);
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedTypes(?string $format): array
    {
        return \in_array($format, [self::FORMAT, self::HALFORMS_FORMAT], true) ? $this->decorated->getSupportedTypes($format) : [];
    }

    /**
     * {@inheritdoc}
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        return $this->decorated->normalize($data, $format, $context);
    }

    /**
     * {@inheritdoc}
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        // prevent the use of lower priority normalizers (e.g. serializer.normalizer.object) for this format
        return \in_array($format, [self::FORMAT, self::HALFORMS_FORMAT], true);
    }

    /**
     * {@inheritdoc}
     *
     * @throws LogicException
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        throw new LogicException(\sprintf('%s is a read-only format.', self::FORMAT));
    }
}
