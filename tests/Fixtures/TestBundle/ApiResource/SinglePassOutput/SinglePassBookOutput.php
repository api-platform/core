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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SinglePassOutput;

use ApiPlatform\Metadata\ApiProperty;

final class SinglePassBookOutput
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $title,
    ) {
    }
}
