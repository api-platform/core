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

final class SinglePassBookSummaryImpl implements SinglePassBookSummary
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly int $id,
        private readonly string $title,
    ) {
    }

    public function getTitle(): string
    {
        return $this->title;
    }
}
