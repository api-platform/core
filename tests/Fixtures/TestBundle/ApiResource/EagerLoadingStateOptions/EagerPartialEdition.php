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
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerEdition;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    operations: [new GetCollection(uriTemplate: '/eager_partial_editions', paginationItemsPerPage: 6, fetchPartial: true, normalizationContext: ['groups' => ['eager_partial']])],
    stateOptions: new Options(entityClass: EagerEdition::class),
)]
#[Map(source: EagerEdition::class)]
class EagerPartialEdition
{
    #[Groups(['eager_partial'])]
    public int $id;

    #[Groups(['eager_partial'])]
    public string $label;

    #[ApiProperty(readableLink: true)]
    #[Groups(['eager_partial'])]
    public EagerPublisherSummary $publisher;
}
