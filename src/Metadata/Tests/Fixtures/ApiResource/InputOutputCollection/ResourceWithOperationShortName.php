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
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Dto\OperationShortName;

#[ApiResource(operations: [
    new Get(shortName: 'OperationShortName'),
    new GetCollection(output: OperationShortName::class),
])]
final class ResourceWithOperationShortName
{
}
