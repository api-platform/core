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
    uriTemplate: 'upgraded_numeric_parameters',
    parameters: [
        'quantity' => new QueryParameter(
            schema: ['oneOf' => [['type' => 'integer'], ['type' => 'array', 'items' => ['type' => 'integer']]]],
            nativeType: new BuiltinType(TypeIdentifier::INT),
            castToNativeType: true,
        ),
    ],
    provider: [self::class, 'provide'],
)]
final class UpgradedNumericParameter
{
    public function __construct(
        public readonly int $id,
        public readonly mixed $quantity,
    ) {
    }

    /**
     * @return list<self>
     */
    public static function provide(Operation $operation): array
    {
        $quantity = $operation->getParameters()?->get('quantity')?->getValue();

        return [new self(1, $quantity instanceof ParameterNotFound ? null : $quantity)];
    }
}
