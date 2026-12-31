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

namespace ApiPlatform\Tests\Functional\SubResource;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\ManyToManyInverseLink\Author;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\ManyToManyInverseLink\Book;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\ManyToManyInverseLink\Store;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class ManyToManyLinkTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [Author::class, Book::class, Store::class];
    }

    protected function setUp(): void
    {
        if ($this->isMongoDB()) {
            $this->markTestSkipped();
        }

        $this->recreateSchema(self::getResources());

        $manager = $this->getManager();
        $authors = $books = [];
        foreach ([1, 2, 3] as $id) {
            $manager->persist($authors[$id] = new Author($id));
        }

        foreach ([10 => [1, 2], 20 => [3]] as $isbn => $ids) {
            $manager->persist($books[$isbn] = new Book($isbn));
            foreach ($ids as $id) {
                $books[$isbn]->authors->add($authors[$id]);
            }
        }

        foreach (['paris' => [10, 20], 'lille' => [10], 'lyon' => [20]] as $code => $isbns) {
            $manager->persist($store = new Store($code));
            foreach ($isbns as $isbn) {
                $store->books->add($books[$isbn]);
            }
        }

        $manager->flush();
        $manager->clear();
    }

    #[DataProvider('provideCollections')]
    public function testGetCollection(string $uri, string $identifier, array $expected): void
    {
        $response = self::createClient()->request('GET', $uri);

        $this->assertResponseIsSuccessful();
        $this->assertEqualsCanonicalizing($expected, array_column($response->toArray()['hydra:member'], $identifier));
    }

    public static function provideCollections(): iterable
    {
        yield 'inverse side' => ['/many_to_many_inverse_link_books/10/stores', 'code', ['paris', 'lille']];
        yield 'nested, identifiers with different names' => ['/many_to_many_inverse_link_stores/paris/books/10/authors', 'id', [1, 2]];
        yield 'nested, not linked' => ['/many_to_many_inverse_link_stores/lyon/books/10/authors', 'id', []];
    }
}
