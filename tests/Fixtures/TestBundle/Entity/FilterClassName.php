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

use ApiPlatform\Doctrine\Orm\Filter\EndSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Doctrine\Orm\Filter\StartSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\WordStartSearchFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ORM\Mapping as ORM;

/**
 * Declares the built-in filters with their class names instead of instances.
 */
#[ORM\Entity]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: 'filter_class_names',
            parameters: [
                'name' => new QueryParameter(filter: ExactFilter::class),
                'contains' => new QueryParameter(filter: PartialSearchFilter::class, property: 'name'),
                'starts' => new QueryParameter(filter: StartSearchFilter::class, property: 'name'),
                'ends' => new QueryParameter(filter: EndSearchFilter::class, property: 'name'),
                'word' => new QueryParameter(filter: WordStartSearchFilter::class, property: 'name'),
                'sort' => new QueryParameter(filter: SortFilter::class, property: 'name'),
            ],
        ),
    ],
)]
class FilterClassName
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 255)]
        public string $name = '',
    ) {
    }
}
