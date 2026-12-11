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

namespace ApiPlatform\JsonSchema\Generator;

use Ramsey\Uuid\UuidInterface;
use Symfony\Component\JsonSchema\ClassSchemaResolver\ClassSchemaResolverInterface;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\DefinitionParent;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;

final class RamseyUuidClassSchemaResolver implements ClassSchemaResolverInterface
{
    public function resolve(ObjectType|GenericType $type, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent = null): ?array
    {
        $class = ($type instanceof GenericType ? $type->getWrappedType() : $type)->getClassName();

        if (!is_a($class, UuidInterface::class, true)) {
            return null;
        }

        return ['type' => 'string', 'format' => 'uuid'];
    }
}
