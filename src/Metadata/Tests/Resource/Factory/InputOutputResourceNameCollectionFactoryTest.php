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

namespace ApiPlatform\Metadata\Tests\Resource\Factory;

use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\Resource\Factory\InputOutputResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\DeclaredResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\DiscriminatedOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\OutputContract;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithAbstractOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithClashingOutputs;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithDeclaredOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithDiscriminatedOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithInterfaceOutput;
use PHPUnit\Framework\TestCase;

class InputOutputResourceNameCollectionFactoryTest extends TestCase
{
    public function testInterfaceOutputIsNotCollected(): void
    {
        $collection = $this->createFactory([ResourceWithInterfaceOutput::class])->create();

        $this->assertFalse($collection->isCollected(OutputContract::class));
        $this->assertSame([ResourceWithInterfaceOutput::class], iterator_to_array($collection));
    }

    public function testAbstractOutputWithoutDiscriminatorMapThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must be a concrete class or carry a discriminator map.');

        $this->createFactory([ResourceWithAbstractOutput::class])->create();
    }

    public function testAbstractOutputWithDiscriminatorMapIsCollected(): void
    {
        $collection = $this->createFactory([ResourceWithDiscriminatedOutput::class])->create();

        $this->assertTrue($collection->isCollected(DiscriminatedOutput::class));
        $this->assertSame('DiscriminatedOutput', $collection->getCollectedShortName(DiscriminatedOutput::class));
        $this->assertSame([ResourceWithDiscriminatedOutput::class, DiscriminatedOutput::class], iterator_to_array($collection));
    }

    public function testOutputsSharingAShortNameThrow(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Two resources share the short name "SharedName"');

        $this->createFactory([ResourceWithClashingOutputs::class])->create();
    }

    public function testDeclaredResourceIsNotCollectedAgain(): void
    {
        $collection = $this->createFactory([ResourceWithDeclaredOutput::class, DeclaredResource::class])->create();

        $this->assertFalse($collection->isCollected(DeclaredResource::class));
        $this->assertSame([ResourceWithDeclaredOutput::class, DeclaredResource::class], iterator_to_array($collection));
    }

    /**
     * @param class-string[] $classes
     */
    private function createFactory(array $classes): InputOutputResourceNameCollectionFactory
    {
        $decorated = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $decorated->method('create')->willReturn(new ResourceNameCollection($classes));

        return new InputOutputResourceNameCollectionFactory($decorated);
    }
}
