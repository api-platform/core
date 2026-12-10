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

use ApiPlatform\Metadata\Extractor\ResourceExtractorInterface;
use ApiPlatform\Metadata\Resource\Factory\InputOutputResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\Metadata\ResourceClassResolver;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\AbstractOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ConcreteOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\DeclaredResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\DiscriminatedOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Dto\OperationShortName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Dto\TwoDeclarationsResource as TwoDeclarationsResourceOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ExtractedResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Left\SharedName as LeftSharedName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\OutputContract;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\PlainOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\PlainOutputChild;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithAbstractOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithClashingOutputs;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithDeclaredOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithDiscriminatedOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithInterfaceOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithNamedOutputs;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithOperationShortName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\ResourceWithPlainOutput;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\Right\SharedName as RightSharedName;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\StaticApiResource;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\InputOutputCollection\TwoDeclarationsResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class InputOutputResourceNameCollectionFactoryTest extends TestCase
{
    public function testInterfaceOutputIsNotCollected(): void
    {
        $collection = $this->createFactory([ResourceWithInterfaceOutput::class])->create();

        $this->assertFalse($collection->isCollected(OutputContract::class));
        $this->assertSame([ResourceWithInterfaceOutput::class], iterator_to_array($collection));
    }

    public function testAbstractOutputWithoutDiscriminatorMapIsNotCollected(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $collection = $this->createFactory([ResourceWithAbstractOutput::class])->create();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([\sprintf('Since api-platform/core 5.1: The abstract class "%s" declared as input or output of "%s" has no discriminator map, it is not collected as a resource. This will throw in 6.0: add a discriminator map listing its concrete classes or declare a concrete class.', AbstractOutput::class, ResourceWithAbstractOutput::class)], $deprecations);
        $this->assertFalse($collection->isCollected(AbstractOutput::class));
        $this->assertSame([ResourceWithAbstractOutput::class], iterator_to_array($collection));
    }

    public function testAbstractOutputWithDiscriminatorMapCollectsItsConcreteClasses(): void
    {
        $factory = $this->createFactory([ResourceWithDiscriminatedOutput::class]);
        $collection = $factory->create();

        $this->assertSame('DiscriminatedOutput', $collection->getCollectedShortName(DiscriminatedOutput::class));
        $this->assertSame('ConcreteOutput', $collection->getCollectedShortName(ConcreteOutput::class));
        $this->assertSame([ResourceWithDiscriminatedOutput::class, DiscriminatedOutput::class, ConcreteOutput::class], iterator_to_array($collection));
        $this->assertTrue((new ResourceClassResolver($factory))->isResourceClass(ConcreteOutput::class));
    }

    public function testSubclassOfACollectedClassIsNotAResource(): void
    {
        $resourceClassResolver = new ResourceClassResolver($this->createFactory([ResourceWithPlainOutput::class]));

        $this->assertTrue($resourceClassResolver->isResourceClass(PlainOutput::class));
        $this->assertFalse($resourceClassResolver->isResourceClass(PlainOutputChild::class));
    }

    public function testOutputsSharingAShortNameGetASuffixedShortName(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(\sprintf('The class "%s" declared as input or output of "%s" shares the short name "SharedName" with "%s", it is collected as "SharedName2". Set a distinct "name" on the input/output declaration.', RightSharedName::class, ResourceWithClashingOutputs::class, LeftSharedName::class));

        $collection = $this->createFactory([ResourceWithClashingOutputs::class], [], $logger)->create();

        $this->assertSame('SharedName', $collection->getCollectedShortName(LeftSharedName::class));
        $this->assertSame('SharedName2', $collection->getCollectedShortName(RightSharedName::class));
    }

    /**
     * @param class-string $resourceClass
     * @param class-string $outputClass
     */
    #[DataProvider('provideOutputsSharingAResourceShortName')]
    public function testOutputSharingAResourceShortNameGetsASuffixedShortName(string $resourceClass, string $outputClass, string $shortName): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(\sprintf('The class "%s" declared as input or output of "%s" shares the short name "%s" with "%2$s", it is collected as "%3$s2". Set a distinct "name" on the input/output declaration.', $outputClass, $resourceClass, $shortName));

        $this->assertSame($shortName.'2', $this->createFactory([$resourceClass], [], $logger)->create()->getCollectedShortName($outputClass));
    }

    public static function provideOutputsSharingAResourceShortName(): iterable
    {
        yield 'class short name of a resource declared twice' => [TwoDeclarationsResource::class, TwoDeclarationsResourceOutput::class, 'TwoDeclarationsResource'];
        yield 'operation short name' => [ResourceWithOperationShortName::class, OperationShortName::class, 'OperationShortName'];
    }

    public function testDeclaredNameOverridesTheShortName(): void
    {
        $collection = $this->createFactory([ResourceWithNamedOutputs::class])->create();

        $this->assertSame('LeftName', $collection->getCollectedShortName(LeftSharedName::class));
        $this->assertSame('SharedName', $collection->getCollectedShortName(RightSharedName::class));
    }

    public function testStaticApiResourceOutputIsCollected(): void
    {
        $this->assertSame('SharedName', $this->createFactory([StaticApiResource::class])->create()->getCollectedShortName(RightSharedName::class));
    }

    public function testExtractedOutputsAreCollected(): void
    {
        $extractor = $this->createStub(ResourceExtractorInterface::class);
        $extractor->method('getResources')->willReturn([
            ExtractedResource::class => [[
                'shortName' => null,
                'output' => PlainOutput::class,
                'operations' => [['output' => ['class' => LeftSharedName::class, 'name' => 'ExtractedName']]],
            ]],
        ]);

        $collection = $this->createFactory([ExtractedResource::class], [$extractor])->create();

        $this->assertSame('PlainOutput', $collection->getCollectedShortName(PlainOutput::class));
        $this->assertSame('ExtractedName', $collection->getCollectedShortName(LeftSharedName::class));
    }

    public function testDeclaredResourceIsNotCollectedAgain(): void
    {
        $collection = $this->createFactory([ResourceWithDeclaredOutput::class, DeclaredResource::class])->create();

        $this->assertFalse($collection->isCollected(DeclaredResource::class));
        $this->assertSame([ResourceWithDeclaredOutput::class, DeclaredResource::class], iterator_to_array($collection));
    }

    /**
     * @param class-string[]                       $classes
     * @param iterable<ResourceExtractorInterface> $extractors
     */
    private function createFactory(array $classes, iterable $extractors = [], ?LoggerInterface $logger = null): InputOutputResourceNameCollectionFactory
    {
        $decorated = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $decorated->method('create')->willReturn(new ResourceNameCollection($classes));

        return new InputOutputResourceNameCollectionFactory($decorated, $extractors, null, $logger);
    }
}
