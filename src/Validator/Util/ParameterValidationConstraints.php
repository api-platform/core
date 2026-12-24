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

namespace ApiPlatform\Validator\Util;

use ApiPlatform\Metadata\Parameter;
use ApiPlatform\OpenApi\Model\Parameter as OpenApiParameter;
use ApiPlatform\State\Parameter\ValueCaster;
use Symfony\Component\TypeInfo\Type\BackedEnumType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\UnionType;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\AtLeastOneOf;
use Symfony\Component\Validator\Constraints\Blank;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\DivisibleBy;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\LessThan;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Sequentially;
use Symfony\Component\Validator\Constraints\Type;
use Symfony\Component\Validator\Constraints\Ulid;
use Symfony\Component\Validator\Constraints\Unique;
use Symfony\Component\Validator\Constraints\Uuid;

/**
 * Helper to get a set of validation constraints for a given Parameter.
 */
trait ParameterValidationConstraints
{
    /**
     * @param Parameter $parameter readonly
     *
     * @return list<Constraint>
     */
    public static function getParameterValidationConstraints(Parameter $parameter, ?array $schema = null, ?bool $required = null, ?OpenApiParameter $openApi = null): array
    {
        $schema ??= $parameter->getSchema();
        $required ??= $parameter->getRequired() ?? false;
        $openApi ??= $parameter->getOpenApi();

        // Filters can expose both "name" and "name[]" even when the inferred native type is scalar.
        $hasArrayVariant = false;
        if (\is_array($openApi)) {
            foreach ($openApi as $variant) {
                if ($openApi[0]->getName() === $parameter->getKey()
                    && $variant->getName() === $parameter->getKey().'[]'
                    && 'array' === ($variant->getSchema()['type'] ?? null)) {
                    $hasArrayVariant = true;
                    break;
                }
            }

            $openApi = $openApi[0];
        } elseif (false === $openApi) {
            $openApi = null;
        }

        $assertions = [];
        $allowEmptyValue = $openApi?->getAllowEmptyValue();
        if (false === ($allowEmptyValue ?? $openApi?->getAllowEmptyValue())) {
            $assertions[] = new NotBlank(allowNull: !$required);
        }

        $minimum = $schema['exclusiveMinimum'] ?? $schema['minimum'] ?? null;
        $exclusiveMinimum = isset($schema['exclusiveMinimum']);
        $maximum = $schema['exclusiveMaximum'] ?? $schema['maximum'] ?? null;
        $exclusiveMaximum = isset($schema['exclusiveMaximum']);

        if (null !== $minimum && null !== $maximum) {
            if (!$exclusiveMinimum && !$exclusiveMaximum) {
                $assertions[] = new Range(min: $minimum, max: $maximum);
            } else {
                $assertions[] = $exclusiveMinimum ? new GreaterThan(value: $minimum) : new GreaterThanOrEqual(value: $minimum);
                $assertions[] = $exclusiveMaximum ? new LessThan(value: $maximum) : new LessThanOrEqual(value: $maximum);
            }
        } elseif (null !== $minimum) {
            $assertions[] = $exclusiveMinimum ? new GreaterThan(value: $minimum) : new GreaterThanOrEqual(value: $minimum);
        } elseif (null !== $maximum) {
            $assertions[] = $exclusiveMaximum ? new LessThan(value: $maximum) : new LessThanOrEqual(value: $maximum);
        }

        if (isset($schema['pattern'])) {
            $assertions[] = new Regex('#'.$schema['pattern'].'#');
        }

        if (isset($schema['maxLength']) || isset($schema['minLength'])) {
            $assertions[] = new Length(min: $schema['minLength'] ?? null, max: $schema['maxLength'] ?? null);
        }

        if (isset($schema['multipleOf'])) {
            $assertions[] = new DivisibleBy(value: $schema['multipleOf']);
        }

        $nativeType = $parameter->getNativeType();
        $enumType = $nativeType && $parameter->getCastToNativeType() ? ValueCaster::resolveEnumType($nativeType) : null;
        $castsToEnum = $enumType instanceof BackedEnumType;

        if ($castsToEnum) {
            $assertions[] = new Choice(choices: $enumType->getClassName()::cases());
        } elseif (isset($schema['enum'])) {
            $assertions[] = new Choice(choices: $schema['enum']);
        }

        $isCollectionType = static fn ($t) => $t instanceof CollectionType;
        $isCollection = $parameter->getNativeType()?->isSatisfiedBy($isCollectionType) ?? false;

        // type-info 7.2
        if (!$isCollection && $parameter->getNativeType() instanceof UnionType) {
            foreach ($parameter->getNativeType()->getTypes() as $t) {
                if ($isCollection = $t->isSatisfiedBy($isCollectionType)) {
                    break;
                }
            }
        }

        if ($isCollection || $hasArrayVariant) {
            if (true === ($parameter->getCastToArray() ?? false)) {
                $assertions = $assertions ? [new All($assertions)] : [];
            } else {
                // Without the guard an array passes comparisons such as GreaterThanOrEqual in the scalar branch.
                // Objects are allowed for values cast to backed enums.
                $assertions = $assertions ? [new AtLeastOneOf([
                    new Sequentially([new Type(type: ['scalar', 'object']), ...$assertions]),
                    new All($assertions),
                ])] : [];
            }
        }

        if ($required && false !== $allowEmptyValue) {
            $assertions[] = new NotNull();
        }

        if (isset($schema['minItems']) || isset($schema['maxItems'])) {
            $assertions[] = new Count(min: $schema['minItems'] ?? null, max: $schema['maxItems'] ?? null);
        }

        if ($schema['uniqueItems'] ?? false) {
            $assertions[] = new Unique();
        }

        if (isset($schema['type']) && 'array' === $schema['type']) {
            $assertions[] = new Type(type: 'array');
        }

        if (isset($schema['type']) && $parameter->getCastToNativeType() && !$castsToEnum) {
            $type = match ($schema['type']) {
                'boolean', 'integer' => $schema['type'],
                'number' => 'float',
                default => null,
            };

            if ($type && ($parameter->getExtraProperties()['native_type_schema'] ?? false)) {
                $typeOrBlank = [new Type(type: $type), new Blank()];
                $assertions[] = new AtLeastOneOf(
                    constraints: [...$typeOrBlank, new All([new AtLeastOneOf($typeOrBlank)])],
                    message: \sprintf('This value should be of type %s.', $type),
                    includeInternalMessages: false,
                );
            } elseif ($type) {
                $assertions[] = new Type(type: $type);
            }
        }

        if (isset($schema['type'], $schema['format']) && 'string' === $schema['type'] && 'uuid' === $schema['format']) {
            $assertions[] = new Uuid();
        }

        if (isset($schema['type'], $schema['format']) && 'string' === $schema['type'] && 'ulid' === $schema['format']) {
            $assertions[] = new Ulid();
        }

        if (isset($schema['oneOf']) && 2 === \count($schema['oneOf'])) {
            $oneOfIndexByType = array_column($schema['oneOf'], null, 'type');
            if (
                'uuid' === ($oneOfIndexByType['string']['format'] ?? '')
                && 'uuid' === ($oneOfIndexByType['array']['items']['format'] ?? '')
            ) {
                $assertions[] = new AtLeastOneOf([
                    new Uuid(),
                    new All([new Uuid()]),
                ]);
            }

            if (
                'ulid' === ($oneOfIndexByType['string']['format'] ?? '')
                && 'ulid' === ($oneOfIndexByType['array']['items']['format'] ?? '')
            ) {
                $assertions[] = new AtLeastOneOf([
                    new Ulid(),
                    new All([new Ulid()]),
                ]);
            }
        }

        return $assertions;
    }
}
