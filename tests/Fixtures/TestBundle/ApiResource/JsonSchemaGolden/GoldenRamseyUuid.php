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
use Ramsey\Uuid\UuidInterface;

#[ApiResource(
    shortName: 'GoldenRamseyUuid',
    operations: [
        new Get(uriTemplate: '/golden_ramsey_uuids/{id}', name: 'golden_ramsey_uuid_get'),
    ],
)]
final class GoldenRamseyUuid
{
    public ?int $id = null;

    public ?UuidInterface $uuid = null;
}
