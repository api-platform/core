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

namespace ApiPlatform\Serializer\Tests;

use ApiPlatform\Metadata\DynamicResource;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Serializer\NamedResourceDenormalizer;
use ApiPlatform\Serializer\ResourceInstantiatorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

class NamedResourceDenormalizerTest extends TestCase
{
    public function testSupportsOnlyNamedResources(): void
    {
        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturnCallback(static fn (string $type): bool => 'DynamicFaq' === $type);

        $denormalizer = new NamedResourceDenormalizer($resourceClassResolver, $this->createStub(ResourceInstantiatorInterface::class));

        $this->assertTrue($denormalizer->supportsDenormalization([], 'DynamicFaq'));
        $this->assertFalse($denormalizer->supportsDenormalization([], 'UnknownName'));
        $this->assertFalse($denormalizer->supportsDenormalization([], \stdClass::class));
    }

    public function testDenormalizeInstantiatesTheRecordWhenThereIsNothingToPopulate(): void
    {
        $data = ['question' => 'Why?'];
        $context = ['resource_class' => 'Other'];

        $instantiator = $this->createMock(ResourceInstantiatorInterface::class);
        $instantiator->expects($this->once())
            ->method('instantiate')
            ->with('DynamicFaq', $context)
            ->willReturn(new DynamicResource('DynamicFaq'));

        $inner = $this->createMock(DenormalizerInterface::class);
        $inner->expects($this->once())
            ->method('denormalize')
            ->with($data, DynamicResource::class, 'jsonld', $this->callback(static function (array $context): bool {
                self::assertInstanceOf(DynamicResource::class, $context[AbstractNormalizer::OBJECT_TO_POPULATE]);
                self::assertSame('DynamicFaq', $context[AbstractNormalizer::OBJECT_TO_POPULATE]->getResource());
                self::assertSame('DynamicFaq', $context['resource_class']);

                return true;
            }))
            ->willReturn(new DynamicResource('DynamicFaq'));

        $denormalizer = new NamedResourceDenormalizer($this->createStub(ResourceClassResolverInterface::class), $instantiator);
        $denormalizer->setDenormalizer($inner);

        $denormalizer->denormalize($data, 'DynamicFaq', 'jsonld', $context);
    }

    public function testDenormalizePopulatesTheGivenRecord(): void
    {
        $data = ['question' => 'Why?'];
        $record = new DynamicResource('DynamicFaq', ['id' => 1]);

        $instantiator = $this->createMock(ResourceInstantiatorInterface::class);
        $instantiator->expects($this->never())->method('instantiate');

        $inner = $this->createMock(DenormalizerInterface::class);
        $inner->expects($this->once())
            ->method('denormalize')
            ->with($data, DynamicResource::class, 'jsonld', $this->callback(static function (array $context) use ($record): bool {
                self::assertSame($record, $context[AbstractNormalizer::OBJECT_TO_POPULATE]);
                self::assertSame('DynamicFaq', $context['resource_class']);

                return true;
            }))
            ->willReturn($record);

        $denormalizer = new NamedResourceDenormalizer($this->createStub(ResourceClassResolverInterface::class), $instantiator);
        $denormalizer->setDenormalizer($inner);

        $denormalizer->denormalize($data, 'DynamicFaq', 'jsonld', [AbstractNormalizer::OBJECT_TO_POPULATE => $record, 'resource_class' => 'Other']);
    }
}
