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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonSchemaGolden;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;

#[ApiResource(
    shortName: 'GoldenArrayShape',
    operations: [
        new Get(uriTemplate: '/golden_array_shapes/{id}', name: 'golden_array_shape_get'),
    ],
)]
final class GoldenArrayShapeResource
{
    public ?int $id = null;

    /** @var array{total: int, failed?: int|null, plain: GoldenPlainObject|null} */
    public array $totals;
}
