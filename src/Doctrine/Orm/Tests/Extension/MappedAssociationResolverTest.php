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

namespace ApiPlatform\Doctrine\Orm\Tests\Extension;

use ApiPlatform\Doctrine\Orm\Extension\MappedAssociationResolver;
use ApiPlatform\Doctrine\Orm\Tests\Fixtures\Model\MappedAssociation\MappedEntity;
use ApiPlatform\Doctrine\Orm\Tests\Fixtures\Model\MappedAssociation\MappedEntityChild;
use ApiPlatform\Doctrine\Orm\Tests\Fixtures\Model\MappedAssociation\MappedShape;
use ApiPlatform\Doctrine\Orm\Tests\Fixtures\Model\MappedAssociation\MappedShapeChild;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\ObjectMapper\Attribute\Map;

final class MappedAssociationResolverTest extends TestCase
{
    #[DataProvider('provideProperties')]
    public function testResolve(string $property, ?string $expected, string $entityClass = MappedEntity::class, string $shapeClass = MappedShape::class): void
    {
        if (!class_exists(Map::class)) {
            $this->markTestSkipped('symfony/object-mapper is not installed.');
        }

        $this->assertSame($expected, (new MappedAssociationResolver())->resolve($entityClass, $shapeClass, $property));
    }

    public function testResolvesWithoutObjectMapper(): void
    {
        $entity = new class {
            public ?string $author = null;
        };
        $shape = new class {
            public ?string $author = null;
        };

        $this->assertSame('author', (new MappedAssociationResolver())->resolve($entity::class, $shape::class, 'author'));
    }

    /**
     * @return iterable<string, array{0: string, 1: string|null, 2?: class-string, 3?: class-string}>
     */
    public static function provideProperties(): iterable
    {
        yield 'same name' => ['author', 'author'];
        yield 'entity condition' => ['hidden', null];
        yield 'entity transform' => ['computed', null];
        yield 'entity rename' => ['renamed', 'original'];
        yield 'conditional entity rename' => ['conditionallyRenamed', null];
        yield 'transformed entity rename' => ['transformedRename', null];
        yield 'entity collection transform' => ['reviews', 'reviews'];
        yield 'shape rename' => ['writer', 'author'];
        yield 'conditional shape rename' => ['maybeAuthor', null];
        yield 'transformed shape rename' => ['authorName', null];
        yield 'callable shape transform' => ['authorSummary', null];
        yield 'collection transform instance' => ['comments', 'reviews'];
        yield 'collection transform class' => ['notes', 'reviews'];
        yield 'collection transform list' => ['ratings', 'reviews'];
        yield 'mixed transform list' => ['mixedTransforms', null];
        yield 'parent private shape rename' => ['inheritedWriter', 'author', MappedEntity::class, MappedShapeChild::class];
        yield 'parent private entity rename' => ['inheritedRename', 'inheritedOriginal', MappedEntityChild::class];
    }
}
