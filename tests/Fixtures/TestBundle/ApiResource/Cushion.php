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

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Tests\Fixtures\TestBundle\Model\Table;

#[ApiResource(operations: [], graphQlOperations: [])]
class Cushion
{
    public string $fabric;

    public ?Table $table = null;

    #[ApiProperty(readableLink: true)]
    public ?Table $displayTable = null;
}
