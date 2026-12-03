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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ViewResolverFactory;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\Dummy;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\DummyCar;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\DummyCarInfo;
use ApiPlatform\Metadata\Tests\Fixtures\ApiResource\RelatedDummy;
use PHPUnit\Framework\TestCase;

final class ViewResolverFactoryTest extends TestCase
{
    public function testResolvesTheOperationAViewIsOf(): void
    {
        $item = new Get(uriTemplate: '/books/{id}{._format}', shortName: 'Book', class: Dummy::class, name: 'item');
        $summary = new Get(uriTemplate: '/books/{id}/summary{._format}', shortName: 'Book', class: Dummy::class, canonicalUriTemplate: '/books/{id}{._format}', output: ['class' => DummyCarInfo::class], name: 'summary');
        $orphan = new Get(uriTemplate: '/books/{id}/orphan{._format}', shortName: 'Book', class: Dummy::class, canonicalUriTemplate: '/nowhere/{id}{._format}', output: ['class' => DummyCarInfo::class], name: 'orphan');
        $sameClass = new Get(uriTemplate: '/books/{id}/same{._format}', shortName: 'Book', class: Dummy::class, canonicalUriTemplate: '/books/{id}{._format}', output: ['class' => Dummy::class], name: 'same_class');
        $cards = new GetCollection(uriTemplate: '/authors/{id}/books{._format}', shortName: 'Author', class: RelatedDummy::class, itemUriTemplate: '/books/{id}', output: ['class' => DummyCar::class], name: 'cards');

        $resourceNameCollectionFactory = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $resourceNameCollectionFactory->method('create')->willReturn(new ResourceNameCollection([RelatedDummy::class, Dummy::class]));

        $resourceMetadataCollectionFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->method('create')->willReturnCallback(static fn (string $resourceClass): ResourceMetadataCollection => Dummy::class === $resourceClass
            ? new ResourceMetadataCollection(Dummy::class, [(new ApiResource())->withOperations(new Operations(['item' => $item, 'summary' => $summary, 'orphan' => $orphan, 'same_class' => $sameClass]))])
            : new ResourceMetadataCollection(RelatedDummy::class, [(new ApiResource())->withOperations(new Operations(['cards' => $cards]))]));

        $viewResolver = (new ViewResolverFactory($resourceNameCollectionFactory, $resourceMetadataCollectionFactory))->create();

        $this->assertSame($item, $viewResolver->getViewOf($summary));
        $this->assertSame($item, $viewResolver->getViewOf($cards));
        $this->assertNull($viewResolver->getViewOf($orphan));
        $this->assertNull($viewResolver->getViewOf($sameClass));
        $this->assertNull($viewResolver->getViewOf($item));
        $this->assertSame([$cards, $summary], $viewResolver->getViews('Book'));
        $this->assertSame($item, $viewResolver->getItemOperation('/books/{id}'));
        $this->assertNull($viewResolver->getItemOperation('/nowhere/{id}{._format}'));
        $this->assertSame('/nowhere/{id}{._format}', $viewResolver->getItemUriTemplate($orphan));
        $this->assertNull($viewResolver->getItemUriTemplate($item));
    }
}
