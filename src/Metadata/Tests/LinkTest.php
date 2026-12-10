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

namespace ApiPlatform\Metadata\Tests;

use ApiPlatform\Metadata\Link;
use PHPUnit\Framework\TestCase;

final class LinkTest extends TestCase
{
    public function testStringableSecurityIsCastToString(): void
    {
        $security = new class implements \Stringable {
            public function __toString(): string
            {
                return 'is_granted("ROLE_USER")';
            }
        };

        $this->assertSame('is_granted("ROLE_USER")', (new Link(security: $security))->getSecurity());
    }
}
