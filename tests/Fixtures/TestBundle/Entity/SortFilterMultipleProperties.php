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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ApiResource(
    operations: [
        new GetCollection(
            parameters: [
                'order[:property]' => new QueryParameter(filter: new SortFilter(), properties: ['name', 'size']),
            ],
        ),
    ],
    graphQlOperations: [
        new QueryCollection(
            parameters: [
                'order[:property]' => new QueryParameter(filter: new SortFilter(), properties: ['name', 'size']),
            ],
        ),
    ],
)]
class SortFilterMultipleProperties
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public string $name = '',
        #[ORM\Column]
        public int $size = 0,
    ) {
    }
}
