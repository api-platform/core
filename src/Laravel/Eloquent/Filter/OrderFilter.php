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

namespace ApiPlatform\Laravel\Eloquent\Filter;

use ApiPlatform\Metadata\JsonSchemaFilterInterface;
use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\SortFilterInterface;
use ApiPlatform\OpenApi\Model\Parameter as OpenApiParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;

final class OrderFilter implements FilterInterface, JsonSchemaFilterInterface, OpenApiParameterFilterInterface, SortFilterInterface
{
    use QueryPropertyTrait;

    /**
     * @param Builder<Model>       $builder
     * @param array<string, mixed> $context
     */
    public function apply(Builder $builder, mixed $values, Parameter $parameter, array $context = []): Builder
    {
        if (!\is_string($values)) {
            $properties = $parameter->getProperties() ?? [];

            foreach ($values as $key => $value) {
                if (!isset($properties[$key])) {
                    continue;
                }
                $builder = $builder->orderBy($properties[$key], $value);
            }

            return $builder;
        }

        $direction = strtolower($values);
        if (!\in_array($direction, ['asc', 'desc'], true)) {
            return $builder;
        }

        $nestedPropertiesInfo = $parameter->getExtraProperties()['nested_properties_info'] ?? [];
        $nestedInfo = $nestedPropertiesInfo ? reset($nestedPropertiesInfo) : null;

        if (!$nestedInfo || 0 === \count($nestedInfo['relation_segments'])) {
            return $builder->orderBy($this->getQueryProperty($parameter), $direction);
        }

        $relationSegments = $nestedInfo['relation_segments'];
        $relationClasses = $nestedInfo['relation_classes'];
        $leafProperty = $nestedInfo['leaf_property'];

        $currentModel = $builder->getModel();
        $currentAlias = $currentModel->getTable();
        $joinedTables = array_map(static fn ($join) => $join->table, $builder->getQuery()->joins ?? []);
        foreach ($relationSegments as $i => $segment) {
            if (!method_exists($currentModel, $segment)) {
                return $builder;
            }

            $relation = $currentModel->{$segment}();
            $relatedTable = $relation->getRelated()->getTable();
            // Alias the join by relation path: ordering on several properties of the same relation,
            // or on a self-referencing relation, must not join the same table twice under the same name.
            $alias = $relatedTable.'_'.implode('_', \array_slice($relationSegments, 0, $i + 1));
            $joinTable = $relatedTable.' as '.$alias;

            if ($relation instanceof BelongsTo) {
                $first = $currentAlias.'.'.$relation->getForeignKeyName();
                $second = $alias.'.'.$relation->getOwnerKeyName();
            } elseif ($relation instanceof HasOneOrMany) {
                $first = $currentAlias.'.'.$relation->getLocalKeyName();
                $second = $alias.'.'.$relation->getForeignKeyName();
            } else {
                return $builder;
            }

            if (!\in_array($joinTable, $joinedTables, true)) {
                $builder->leftJoin($joinTable, $first, '=', $second);
                $joinedTables[] = $joinTable;
            }

            $nextClass = $relationClasses[$i + 1] ?? null;
            /** @var Model $currentModel */
            $currentModel = $nextClass ? new $nextClass() : $relation->getRelated();
            $currentAlias = $alias;
        }

        $builder->select($builder->getModel()->getTable().'.*');

        return $builder->orderBy($currentAlias.'.'.$leafProperty, $direction);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSchema(Parameter $parameter): array
    {
        return ['type' => 'string', 'enum' => ['asc', 'desc', 'ASC', 'DESC']];
    }

    /**
     * @return OpenApiParameter[]
     */
    public function getOpenApiParameters(Parameter $parameter): array
    {
        return [new OpenApiParameter(name: $parameter->getKey(), in: 'query')];
    }
}
