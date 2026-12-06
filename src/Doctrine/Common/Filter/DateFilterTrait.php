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

namespace ApiPlatform\Doctrine\Common\Filter;

use ApiPlatform\Doctrine\Common\PropertyHelperTrait;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Parameter as OpenApiParameter;

/**
 * Trait for filtering the collection by date intervals.
 *
 * @author Kévin Dunglas <dunglas@gmail.com>
 * @author Théo FIDRY <theo.fidry@gmail.com>
 * @author Alan Poulain <contact@alanpoulain.eu>
 */
trait DateFilterTrait
{
    use PropertyHelperTrait;

    /**
     * {@inheritdoc}
     */
    public function getDescription(string $resourceClass): array
    {
        $description = [];

        $properties = $this->getProperties();
        if (null === $properties) {
            $properties = array_fill_keys($this->getClassMetadata($resourceClass)->getFieldNames(), null);
        }

        foreach ($properties as $property => $nullManagement) {
            if (!$this->isPropertyMapped($property, $resourceClass) || !$this->isDateField($property, $resourceClass)) {
                continue;
            }

            $description += $this->getFilterDescription($property, self::PARAMETER_BEFORE);
            $description += $this->getFilterDescription($property, self::PARAMETER_STRICTLY_BEFORE);
            $description += $this->getFilterDescription($property, self::PARAMETER_AFTER);
            $description += $this->getFilterDescription($property, self::PARAMETER_STRICTLY_AFTER);
        }

        return $description;
    }

    /**
     * @return array{type: 'object', properties: array<string, array<string, string>>, additionalProperties: false}
     */
    public function getSchema(Parameter $parameter): array
    {
        $schema = null === $this->format ? ['type' => 'string', 'format' => 'date'] : ['type' => 'string'];

        return [
            'type' => 'object',
            'properties' => array_fill_keys([self::PARAMETER_AFTER, self::PARAMETER_BEFORE, self::PARAMETER_STRICTLY_AFTER, self::PARAMETER_STRICTLY_BEFORE], $schema),
            'additionalProperties' => false,
        ];
    }

    public function getOpenApiParameters(Parameter $parameter): array
    {
        $in = $parameter instanceof QueryParameter ? 'query' : 'header';
        $key = $parameter->getKey();
        $properties = $this->getSchema($parameter)['properties'];

        return [
            new OpenApiParameter(name: $key.'[after]', in: $in, schema: $properties['after']),
            new OpenApiParameter(name: $key.'[before]', in: $in, schema: $properties['before']),
            new OpenApiParameter(name: $key.'[strictly_after]', in: $in, schema: $properties['strictly_after']),
            new OpenApiParameter(name: $key.'[strictly_before]', in: $in, schema: $properties['strictly_before']),
        ];
    }

    abstract protected function getProperties(): ?array;

    abstract protected function normalizePropertyName(string $property): string;

    /**
     * Yields the values to filter by, keyed by denormalized property.
     *
     * @param array<string, mixed> $context
     *
     * @return iterable<string, array<mixed>>
     */
    private function getFilterValues(array $context, string $resourceClass): iterable
    {
        foreach ($context['filters'] ?? [] as $property => $value) {
            $property = $this->denormalizePropertyName($property);

            // Expect $value to be an array having the period as keys and the date value as values
            if (
                \is_array($value)
                && $this->isPropertyEnabled($property, $resourceClass)
                && $this->isPropertyMapped($property, $resourceClass)
                && $this->isDateField($property, $resourceClass)
            ) {
                yield $property => $value;
            }
        }
    }

    /**
     * Determines whether the given property refers to a date field.
     */
    protected function isDateField(string $property, string $resourceClass): bool
    {
        return isset(self::DOCTRINE_DATE_TYPES[(string) $this->getDoctrineFieldType($property, $resourceClass)]);
    }

    /**
     * Gets filter description.
     */
    protected function getFilterDescription(string $property, string $period): array
    {
        $propertyName = $this->normalizePropertyName($property);

        return [
            \sprintf('%s[%s]', $propertyName, $period) => [
                'property' => $propertyName,
                'type' => \DateTimeInterface::class,
                'required' => false,
            ],
        ];
    }

    private function normalizeValue(mixed $value, string $operator): ?string
    {
        if (false === \is_string($value)) {
            $this->getLogger()->notice('Invalid filter ignored', [
                'exception' => new InvalidArgumentException(\sprintf('Invalid value for "[%s]", expected string', $operator)),
            ]);

            return null;
        }

        if ('' === $value) {
            $this->getLogger()->notice('Invalid filter ignored', [
                'exception' => new InvalidArgumentException(\sprintf('Invalid value for "[%s]", expected non-empty string', $operator)),
            ]);

            return null;
        }

        return $value;
    }

    private function createDateFromValue(string $value, bool $immutable, ?string $format): ?\DateTimeInterface
    {
        if (null === $format) {
            try {
                return $immutable ? new \DateTimeImmutable($value) : new \DateTime($value);
            } catch (\Exception) {
                return null;
            }
        }

        // "!" resets unparsed fields to the epoch, otherwise they take the current time
        $pattern = str_starts_with($format, '!') || str_contains($format, '|') ? $format : '!'.$format;
        $date = $immutable ? \DateTimeImmutable::createFromFormat($pattern, $value) : \DateTime::createFromFormat($pattern, $value);
        $errors = \DateTimeImmutable::getLastErrors();

        if (false === $date || (false !== $errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return $date;
    }

    /**
     * Gets the date to compare the field with, null if the value is invalid.
     */
    private function getFilterDate(mixed $value, string $operator, string $field, bool $immutable): ?\DateTimeInterface
    {
        $value = $this->normalizeValue($value, $operator);

        if (null === $value) {
            return null;
        }

        $date = $this->createDateFromValue($value, $immutable, $this->format);

        if (null === $date) {
            $this->getLogger()->notice('Invalid filter ignored', [
                'exception' => new InvalidArgumentException($this->getInvalidDateMessage($field, $this->format)),
            ]);
        }

        return $date;
    }

    /**
     * Determines whether null values match the operator, according to the null management.
     */
    private function isNullIncluded(string $operator, ?string $nullManagement): bool
    {
        return (self::INCLUDE_NULL_BEFORE === $nullManagement && \in_array($operator, [self::PARAMETER_BEFORE, self::PARAMETER_STRICTLY_BEFORE], true))
            || (self::INCLUDE_NULL_AFTER === $nullManagement && \in_array($operator, [self::PARAMETER_AFTER, self::PARAMETER_STRICTLY_AFTER], true))
            || (self::INCLUDE_NULL_BEFORE_AND_AFTER === $nullManagement && \in_array($operator, [self::PARAMETER_AFTER, self::PARAMETER_STRICTLY_AFTER, self::PARAMETER_BEFORE, self::PARAMETER_STRICTLY_BEFORE], true));
    }

    private function getInvalidDateMessage(string $field, ?string $format): string
    {
        if (null === $format) {
            return \sprintf('The field "%s" has a wrong date format. Use one accepted by the \DateTime constructor', $field);
        }

        return \sprintf('The field "%s" has a wrong date format. Expected format "%s"', $field, $format);
    }
}
