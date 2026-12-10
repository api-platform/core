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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions;

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerEdition;
use Symfony\Component\ObjectMapper\Attribute\Map;

#[ApiResource(
    operations: [new GetCollection(uriTemplate: '/eager_output_driven_editions', paginationItemsPerPage: 6, output: EagerEditionWithPublisherOutput::class)],
    stateOptions: new Options(entityClass: EagerEdition::class),
)]
#[Map(source: EagerEdition::class)]
class EagerOutputDrivenEdition
{
    public int $id;

    public string $label;
}
