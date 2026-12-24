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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\State\ParameterNotFound;

/**
 * Lists the parameters that received a value.
 */
#[ApiResource(
    operations: [new Get()],
    graphQlOperations: [
        new QueryCollection(
            paginationEnabled: false,
            provider: [self::class, 'provide'],
            parameters: [
                'parent.name' => new QueryParameter(),
                'search[:property]' => new QueryParameter(properties: ['name', 'parent.name']),
            ],
        ),
    ],
)]
class GraphQlNestedParameter
{
    public function __construct(
        public int $id,
        public string $name,
        public ?self $parent = null,
    ) {
    }

    /**
     * @return list<self>
     */
    public static function provide(Operation $operation): array
    {
        $received = [];
        foreach ($operation->getParameters() ?? [] as $parameter) {
            if (!($value = $parameter->getValue()) instanceof ParameterNotFound) {
                $received[] = new self(\count($received) + 1, $parameter->getKey().'='.$value);
            }
        }

        return $received;
    }
}
