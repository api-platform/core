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

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;

#[ApiResource(
    shortName: 'JsonApiInheritedRelationOwner',
    formats: ['jsonapi' => ['application/vnd.api+json']],
    operations: [new Get(uriTemplate: '/jsonapi_inherited_relation_owners/{id}', provider: [self::class, 'provide'])],
)]
class InheritedRelationOwner
{
    #[ApiProperty(identifier: true)]
    public int $id = 1;

    public ?InheritedRelatedChild $child = null;

    /**
     * @var list<InheritedRelatedChild>
     */
    public array $children = [];

    public static function provide(): self
    {
        $owner = new self();
        $owner->child = new InheritedRelatedChild(1);
        $owner->children = [new InheritedRelatedChild(1), new InheritedRelatedChild(2)];

        return $owner;
    }
}
