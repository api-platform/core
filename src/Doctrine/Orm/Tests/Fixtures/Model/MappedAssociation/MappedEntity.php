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

namespace ApiPlatform\Doctrine\Orm\Tests\Fixtures\Model\MappedAssociation;

use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Transform\MapCollection;

#[Map(target: MappedShape::class)]
class MappedEntity
{
    public ?object $author = null;

    #[Map(if: false)]
    public ?object $hidden = null;

    #[Map(transform: 'strval')]
    public ?object $computed = null;

    #[Map(target: 'renamed')]
    public ?object $original = null;

    #[Map(target: 'conditionallyRenamed', if: 'is_object')]
    public ?object $conditional = null;

    #[Map(target: 'transformedRename', transform: 'strval')]
    public ?object $transformedSource = null;

    #[Map(transform: new MapCollection())]
    public iterable $reviews = [];
}
