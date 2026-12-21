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

namespace ApiPlatform\Tests\Functional\Parameters;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\Document\SortFilterMultipleProperties as DocumentSortFilterMultipleProperties;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\SortFilterMultipleProperties;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class SortFilterMultiplePropertiesTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [SortFilterMultipleProperties::class];
    }

    protected function setUp(): void
    {
        $resource = $this->isMongoDB() ? DocumentSortFilterMultipleProperties::class : SortFilterMultipleProperties::class;
        $this->recreateSchema([$resource]);

        $manager = $this->getManager();
        foreach ([['b', 2], ['a', 1], ['b', 1]] as [$name, $size]) {
            $manager->persist(new $resource($name, $size));
        }
        $manager->flush();
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideQueries')]
    public function testPropertiesAreSortedInTheOrderOfTheRequest(string $query, array $expected): void
    {
        $response = self::createClient()->request('GET', 'sort_filter_multiple_properties?'.$query);

        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, array_map(static fn (array $item): string => $item['name'].$item['size'], $response->toArray()['hydra:member']));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideQueries(): iterable
    {
        yield 'name first' => ['order[name]=asc&order[size]=asc', ['a1', 'b1', 'b2']];
        yield 'size first' => ['order[size]=asc&order[name]=desc', ['b1', 'a1', 'b2']];
        yield 'size first, same directions' => ['order[size]=desc&order[name]=asc', ['b2', 'a1', 'b1']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideQueriesWithSeparateFilters')]
    public function testPropertiesWithSeparateFiltersAreSortedInTheOrderOfTheRequest(string $query, array $expected): void
    {
        $resource = $this->isMongoDB() ? DocumentSortFilterMultipleProperties::class : SortFilterMultipleProperties::class;
        $manager = $this->getManager();
        $manager->persist(new $resource('a', null));
        $manager->flush();

        $response = self::createClient()->request('GET', 'sort_filter_multiple_properties_separate_filters?'.$query);

        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, array_map(static fn (array $item): string => $item['name'].($item['size'] ?? ''), $response->toArray()['hydra:member']));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideQueriesWithSeparateFilters(): iterable
    {
        yield 'size first' => ['order[size]=asc&order[name]=desc', ['b1', 'a1', 'b2', 'a']];
        yield 'size first, nulls of its own filter' => ['order[size]=asc&order[name]=asc', ['a1', 'b1', 'b2', 'a']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideGraphQlOrders')]
    public function testPropertiesAreSortedInTheOrderOfTheGraphQlArgument(string $order, array $expected): void
    {
        $response = self::createClient()->request('POST', '/graphql', ['json' => [
            'query' => "{ sortFilterMultipleProperties(order: $order) { edges { node { name size } } } }",
        ]]);

        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, array_map(static fn (array $edge): string => $edge['node']['name'].$edge['node']['size'], $response->toArray()['data']['sortFilterMultipleProperties']['edges']));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideGraphQlOrders(): iterable
    {
        yield 'name first' => ['[{name: "ASC"}, {size: "DESC"}]', ['a1', 'b2', 'b1']];
        yield 'size first' => ['[{size: "ASC"}, {name: "DESC"}]', ['b1', 'a1', 'b2']];
        yield 'only size' => ['[{size: "ASC"}]', ['a1', 'b1', 'b2']];
    }
}
