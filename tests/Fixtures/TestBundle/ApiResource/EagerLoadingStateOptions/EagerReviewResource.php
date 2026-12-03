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
use ApiPlatform\Metadata\Get;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerReview;
use Symfony\Component\ObjectMapper\Attribute\Map;

#[ApiResource(
    operations: [new Get(uriTemplate: '/eager_review_resources/{id}')],
    stateOptions: new Options(entityClass: EagerReview::class),
)]
#[Map(source: EagerReview::class)]
class EagerReviewResource
{
    public int $id;
    public int $rating;
}
