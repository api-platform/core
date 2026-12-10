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

namespace ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Left\SharedName as LeftSharedName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Right\SharedName as RightSharedName;

#[ApiResource(operations: [
    new Get(output: ['class' => LeftSharedName::class, 'name' => 'LeftName']),
    new GetCollection(output: RightSharedName::class),
])]
final class ResourceWithNamedOutputs
{
}
