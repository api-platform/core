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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;

#[ApiResource(
    shortName: 'JsonApiAlternatePatchableDummy',
    uriTemplate: '/jsonapi_alternate_patchable_dummies/{id}',
    operations: [new Get(), new Patch()],
    provider: [self::class, 'provide'],
)]
#[ApiResource(
    shortName: 'JsonApiAlternatePatchableDummy',
    uriTemplate: '/jsonapi_groups/{group}/patchable_dummies/{id}',
    uriVariables: ['group' => new Link(fromClass: self::class, identifiers: ['group']), 'id' => new Link(fromClass: self::class, identifiers: ['id'])],
    operations: [new Get(), new Patch()],
    provider: [self::class, 'provide'],
)]
class AlternatePatchableDummy
{
    public int $id = 1;

    public string $group = 'a';

    public string $name = 'original';

    public static function provide(): self
    {
        return new self();
    }
}
