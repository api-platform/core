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

namespace ApiPlatform\Tests\Fixtures\TestBundle\Document;

use ApiPlatform\Doctrine\Odm\Filter\EndSearchFilter;
use ApiPlatform\Doctrine\Odm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Odm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Odm\Filter\SortFilter;
use ApiPlatform\Doctrine\Odm\Filter\StartSearchFilter;
use ApiPlatform\Doctrine\Odm\Filter\WordStartSearchFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Doctrine\ODM\MongoDB\Mapping\Annotations as ODM;

/**
 * Declares the built-in filters with their class names instead of instances.
 */
#[ODM\Document]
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
    #[ODM\Id(type: 'int', strategy: 'INCREMENT')]
    public ?int $id = null;

    public function __construct(
        #[ODM\Field(type: 'string')]
        public string $name = '',
    ) {
    }
}
