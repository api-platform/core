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

use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\Metadata\ResourceClassResolver;
use PHPUnit\Framework\TestCase;

class ResourceClassResolverTest extends TestCase
{
    public function testNonClassResourceName(): void
    {
        $factory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $factory->method('create')->willReturn(new ResourceNameCollection(['DynamicFaq']));
        $resolver = new ResourceClassResolver($factory);

        $this->assertTrue($resolver->isResourceClass('DynamicFaq'));
        $this->assertFalse($resolver->isResourceClass('Unknown'));
        $this->assertSame('DynamicFaq', $resolver->getResourceClass(null, 'DynamicFaq'));
    }
}
