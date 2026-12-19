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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\State\ParameterNotFound;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\TypeIdentifier;

#[GetCollection(
    uriTemplate: 'native_type_parameters',
    parameters: [
        'quantity' => new QueryParameter(nativeType: new BuiltinType(TypeIdentifier::INT), castToNativeType: true),
        'ratio' => new QueryParameter(nativeType: new BuiltinType(TypeIdentifier::FLOAT), castToNativeType: true),
        'active' => new QueryParameter(nativeType: new BuiltinType(TypeIdentifier::BOOL), castToNativeType: true),
        'custom' => new QueryParameter(nativeType: new BuiltinType(TypeIdentifier::INT), castToNativeType: true, castFn: [self::class, 'toCode']),
        'count' => new QueryParameter(schema: ['type' => 'integer'], castToNativeType: true),
    ],
    provider: [self::class, 'provide'],
)]
final class NativeTypeParameter
{
    public function __construct(
        public readonly int $id,
        public readonly array $values,
    ) {
    }

    /**
     * @return list<self>
     */
    public static function provide(Operation $operation): array
    {
        $values = [];
        foreach ($operation->getParameters() ?? [] as $key => $parameter) {
            if (!($value = $parameter->getValue()) instanceof ParameterNotFound) {
                $values[$key] = $value;
            }
        }

        return [new self(1, $values)];
    }

    public static function toCode(mixed $value): string
    {
        return 'code-'.$value;
    }
}
