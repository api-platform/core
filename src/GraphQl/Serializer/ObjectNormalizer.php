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

namespace ApiPlatform\GraphQl\Serializer;

use ApiPlatform\Metadata\IdentifiersExtractorInterface;
use ApiPlatform\Metadata\IriConverterInterface;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Passes through to the decorated normalizer, and ensures the result is an array.
 */
final class ObjectNormalizer implements NormalizerInterface
{
    public const FORMAT = 'graphql';
    /**
     * @deprecated since API Platform 5.1, use ItemNormalizer::ITEM_RESOURCE_CLASS_KEY instead
     */
    public const ITEM_RESOURCE_CLASS_KEY = ItemNormalizer::ITEM_RESOURCE_CLASS_KEY;
    /**
     * @deprecated since API Platform 5.1, use ItemNormalizer::ITEM_IDENTIFIERS_KEY instead
     */
    public const ITEM_IDENTIFIERS_KEY = ItemNormalizer::ITEM_IDENTIFIERS_KEY;

    public function __construct(private readonly NormalizerInterface $decorated, ?IriConverterInterface $iriConverter = null, ?IdentifiersExtractorInterface $identifiersExtractor = null)
    {
        if (null !== $iriConverter) {
            trigger_deprecation('api-platform/core', '5.1', 'Passing an "%s" to "%s" is deprecated and has no effect, the argument will be removed in 6.0.', IriConverterInterface::class, self::class);
        }

        if (null !== $identifiersExtractor) {
            trigger_deprecation('api-platform/core', '5.1', 'Passing an "%s" to "%s" is deprecated and has no effect, the argument will be removed in 6.0.', IdentifiersExtractorInterface::class, self::class);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return self::FORMAT === $format && $this->decorated->supportsNormalization($data, $format, $context);
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedTypes(?string $format): array
    {
        return self::FORMAT === $format ? $this->decorated->getSupportedTypes($format) : [];
    }

    /**
     * {@inheritdoc}
     *
     * @throws UnexpectedValueException
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        $normalizedData = $this->decorated->normalize($data, $format, $context);

        if (!\is_array($normalizedData)) {
            throw new UnexpectedValueException('Expected data to be an array.');
        }

        return $normalizedData;
    }
}
