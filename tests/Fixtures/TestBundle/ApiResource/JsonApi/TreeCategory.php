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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;

#[ApiResource(
    shortName: 'JsonApiTreeCategory',
    operations: [
        new Get(uriTemplate: '/jsonapi_tree_categories/{id}', provider: [self::class, 'provide']),
        new GetCollection(uriTemplate: '/jsonapi_tree_categories', provider: [self::class, 'provideCollection']),
    ],
)]
final class TreeCategory
{
    public function __construct(
        public int $id,
        public string $name,
        public ?self $parent = null,
    ) {
    }

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        return self::provideCollection()[$uriVariables['id'] - 1];
    }

    /**
     * @return self[]
     */
    public static function provideCollection(): array
    {
        $archive = new self(9, 'Archive');
        $food = new self(1, 'Food');
        $fruits = new self(2, 'Fruits', $food);

        return [$food, $fruits, new self(3, 'Apples', $fruits), new self(4, 'Seeds', $archive), new self(5, 'Tools', $archive)];
    }
}
