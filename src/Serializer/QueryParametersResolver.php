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

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\Util\ClassInfoTrait;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

/**
 * Resolves the values of the "queryParameters" option of ApiProperty.
 *
 * @internal
 */
final class QueryParametersResolver
{
    use ClassInfoTrait;

    private readonly ?ExpressionLanguage $expressionLanguage;

    public function __construct(
        private readonly IriConverterInterface $iriConverter,
        private readonly ResourceClassResolverInterface $resourceClassResolver,
        ?ExpressionLanguage $expressionLanguage = null,
    ) {
        $this->expressionLanguage = $expressionLanguage ?? (class_exists(ExpressionLanguage::class) ? new ExpressionLanguage() : null);
    }

    /**
     * @param array<string, mixed> $queryParameters
     *
     * @return array<string, string|array<mixed>>|null null when a parameter has no value, the link must be omitted as it would target an unfiltered collection
     */
    public function resolve(array $queryParameters, object $object): ?array
    {
        $resolved = [];
        foreach ($queryParameters as $name => $value) {
            if (null === $resolvedValue = $this->resolveValue($name, $value, $object)) {
                return null;
            }

            $resolved[$name] = $resolvedValue;
        }

        return $resolved;
    }

    /**
     * @return string|array<mixed>|null
     */
    private function resolveValue(string $name, mixed $value, object $object): string|array|null
    {
        if (\is_string($value) && str_starts_with($value, '@=')) {
            if (null === $this->expressionLanguage) {
                throw new \LogicException('The "@=" expression syntax cannot be used without the Expression Language component. Try running "composer require symfony/expression-language".');
            }

            return $this->normalizeValue($name, $this->expressionLanguage->evaluate(substr($value, 2), ['object' => $object]));
        }

        if (\is_array($value)) {
            return $this->mapValues($value, fn (mixed $item): string|array|null => $this->resolveValue($name, $item, $object));
        }

        return $this->normalizeValue($name, $value);
    }

    /**
     * @return string|array<mixed>|null
     */
    private function normalizeValue(string $name, mixed $value): string|array|null
    {
        if (null === $value) {
            return null;
        }

        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (\is_scalar($value)) {
            return (string) $value;
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::RFC3339);
        }

        if (\is_object($value) && $this->resourceClassResolver->isResourceClass($this->getObjectClass($value))) {
            return $this->iriConverter->getIriFromResource($value);
        }

        if (is_iterable($value)) {
            return $this->mapValues($value, fn (mixed $item): string|array|null => $this->normalizeValue($name, $item));
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        throw new InvalidArgumentException(\sprintf('The value of the query parameter "%s" cannot be converted to a string, "%s" given.', $name, get_debug_type($value)));
    }

    /**
     * @param iterable<mixed>                             $values
     * @param callable(mixed): (string|array<mixed>|null) $callback
     *
     * @return array<mixed>|null
     */
    private function mapValues(iterable $values, callable $callback): ?array
    {
        $mapped = [];
        foreach ($values as $key => $value) {
            if (null === $mappedValue = $callback($value)) {
                return null;
            }

            if (\is_string($key)) {
                $mapped[$key] = $mappedValue;
            } else {
                $mapped[] = $mappedValue;
            }
        }

        return $mapped ?: null;
    }
}
