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
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Tests\Fixtures\TestBundle\Dto\DenormalizationCollectionItem;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/denormalization_collection_resources',
            processor: self::class.'::process',
        ),
        new Post(
            uriTemplate: '/denormalization_collection_resources_collect',
            processor: self::class.'::process',
            collectDenormalizationErrors: true,
        ),
    ],
)]
class DenormalizationCollectionResource
{
    public int $id = 1;

    /** @var DenormalizationCollectionItem[] */
    public array $items = [];

    /** @var DenormalizationCollectionItem[] */
    #[Assert\Count(max: 10)]
    public array $constrainedItems = [];

    /** @var DenormalizationCollectionItem[]|string */
    public array|string $itemsOrString = [];

    public static function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        return $data;
    }
}
