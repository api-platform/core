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

use ApiPlatform\Doctrine\Orm\Filter\AbstractFilter;
use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\Document\FilteredDateParameter as FilteredDateParameterDocument;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\FilteredDateParameter;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use Doctrine\ODM\MongoDB\MongoDBException;
use PHPUnit\Framework\Attributes\DataProvider;

final class DateFilterTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [FilteredDateParameter::class];
    }

    public function testDateFilterIsStandalone(): void
    {
        self::assertNotContains(
            AbstractFilter::class,
            class_parents(DateFilter::class) ?: [],
            'DateFilter must not extend the deprecated AbstractFilter (5.0 standalone rewrite).'
        );
    }

    /**
     * @throws \Throwable
     */
    protected function setUp(): void
    {
        $entityClass = $this->isMongoDB() ? FilteredDateParameterDocument::class : FilteredDateParameter::class;

        $this->recreateSchema([$entityClass]);
        $this->loadFixtures($entityClass);
    }

    #[DataProvider('dateFilterScenariosProvider')]
    public function testDateFilterResponses(string $url, int $expectedCount): void
    {
        $response = self::createClient()->request('GET', $url);
        $this->assertResponseIsSuccessful();

        $responseData = $response->toArray();
        $filteredItems = $responseData['hydra:member'];

        $this->assertCount($expectedCount, $filteredItems, \sprintf('Expected %d items for URL %s', $expectedCount, $url));
    }

    public static function dateFilterScenariosProvider(): \Generator
    {
        yield 'created_at_after' => ['/filtered_date_parameters?createdAt[after]=2024-01-01', 3];
        yield 'created_at_before' => ['/filtered_date_parameters?createdAt[before]=2024-12-31', 3];
        yield 'created_at_before_single_result' => ['/filtered_date_parameters?createdAt[before]=2024-01-02', 1];
        yield 'created_at_strictly_after' => ['/filtered_date_parameters?createdAt[strictly_after]=2024-01-01', 2];
        yield 'created_at_strictly_before' => ['/filtered_date_parameters?createdAt[strictly_before]=2024-12-31T23:59:59Z', 3];
        yield 'created_at_after_empty_value' => ['/filtered_date_parameters?createdAt[after]=', 4];
        yield 'date_alias_after' => ['/filtered_date_parameters?date[after]=2024-01-01', 3];
        yield 'date_alias_before' => ['/filtered_date_parameters?date[before]=2024-12-31', 3];
        yield 'date_alias_before_first' => ['/filtered_date_parameters?date[before]=2024-01-02', 1];
        yield 'date_alias_strictly_after' => ['/filtered_date_parameters?date[strictly_after]=2024-01-01', 2];
        yield 'date_alias_strictly_before' => ['/filtered_date_parameters?date[strictly_before]=2024-12-31T23:59:59Z', 3];
        yield 'date_alias_include_null_always_after_date' => ['/filtered_date_parameters?date_include_null_always[after]=2024-06-15', 3];
        yield 'date_alias_include_null_always_before_date' => ['/filtered_date_parameters?date_include_null_always[before]=2024-06-14', 2];
        yield 'date_alias_include_null_always_before_all_date' => ['/filtered_date_parameters?date_include_null_always[before]=2024-12-31', 4];
        yield 'date_alias_old_way' => ['/filtered_date_parameters?date_old_way[before]=2024-06-14', 2];
        yield 'date_alias_old_way_after_last_one' => ['/filtered_date_parameters?date_old_way[after]=2024-12-31', 1];
        // ComparisonFilter(ExactFilter) on date column
        yield 'comparison_gt' => ['/filtered_date_parameters?createdAtComparison[gt]=2024-01-01', 2];
        yield 'comparison_gte' => ['/filtered_date_parameters?createdAtComparison[gte]=2024-01-01', 3];
        yield 'comparison_lt' => ['/filtered_date_parameters?createdAtComparison[lt]=2024-12-25', 2];
        yield 'comparison_lte' => ['/filtered_date_parameters?createdAtComparison[lte]=2024-12-25', 3];
        yield 'comparison_gt_and_lt' => ['/filtered_date_parameters?createdAtComparison[gt]=2024-01-01&createdAtComparison[lt]=2024-12-25', 1];
    }

    #[DataProvider('dateFilterInvalidValuesProvider')]
    public function testDateFilterRejectsInvalidValues(string $url, string $propertyPath): void
    {
        self::createClient()->request('GET', $url);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains(['violations' => [['propertyPath' => $propertyPath]]]);
    }

    public static function dateFilterInvalidValuesProvider(): \Generator
    {
        yield 'created_at_array_value' => ['/filtered_date_parameters?createdAt[after][]=2024-01-01', 'createdAt[after]'];
        yield 'created_at_formatted_array_value' => ['/filtered_date_parameters?createdAtFormatted[before][]=15/06/2024', 'createdAtFormatted[before]'];
        yield 'created_at_unknown_operator' => ['/filtered_date_parameters?createdAt[foo]=2024-01-01', 'createdAt[foo]'];
        yield 'created_at_without_operator' => ['/filtered_date_parameters?createdAt=2024-01-01', 'createdAt'];
        yield 'created_at_null_value' => ['/filtered_date_parameters?createdAt=null', 'createdAt'];
        yield 'created_at_empty_value' => ['/filtered_date_parameters?createdAt=', 'createdAt'];
        yield 'date_null_value_alias' => ['/filtered_date_parameters?date=null', 'date'];
        yield 'date_empty_value_alias' => ['/filtered_date_parameters?date=', 'date'];
        yield 'date_alias__include_null_always_with_null_alias' => ['/filtered_date_parameters?date_include_null_always=null', 'date_include_null_always'];
        yield 'date__alias_include_null_always_with_empty_alias' => ['/filtered_date_parameters?date_include_null_always=', 'date_include_null_always'];
        yield 'date_alias_old_way_with_null_alias' => ['/filtered_date_parameters?date_old_way=null', 'date_old_way'];
        yield 'date__alias_old_way_with_empty_alias' => ['/filtered_date_parameters?date_old_way=', 'date_old_way'];
    }

    public function testOpenApiOperatorParametersAreScalar(): void
    {
        $parameters = self::createClient()->request('GET', '/docs', [
            'headers' => ['Accept' => 'application/vnd.openapi+json'],
        ])->toArray()['paths']['/filtered_date_parameters']['get']['parameters'];
        $dateParameters = array_values(array_filter($parameters, static fn (array $p): bool => str_starts_with($p['name'], 'createdAtFormatted[')));

        $this->assertSame(['createdAtFormatted[after]', 'createdAtFormatted[before]', 'createdAtFormatted[strictly_after]', 'createdAtFormatted[strictly_before]'], array_column($dateParameters, 'name'));
        foreach ($dateParameters as $parameter) {
            $this->assertSame(['type' => 'string'], $parameter['schema'], $parameter['name']);
        }
    }

    public function testDateFilterWithInputFormat(): void
    {
        $client = self::createClient();

        $items = $client->request('GET', '/filtered_date_parameters?createdAtFormatted[before]=15/06/2024')->toArray()['hydra:member'];
        $this->assertCount(2, $items);
        $this->assertSame(['2024-01-01', '2024-06-15'], array_map(static fn (array $item): string => substr($item['createdAt'], 0, 10), $items));

        $items = $client->request('GET', '/filtered_date_parameters?createdAtFormatted[strictly_before]=15/06/2024')->toArray()['hydra:member'];
        $this->assertCount(1, $items);
        $this->assertSame('2024-01-01', substr($items[0]['createdAt'], 0, 10));

        $items = $client->request('GET', '/filtered_date_parameters?createdAtFormatted[after]=15/06/2024')->toArray()['hydra:member'];
        $this->assertCount(2, $items);

        $this->assertCount(4, $client->request('GET', '/filtered_date_parameters?createdAtFormatted[before]=2024-06-15')->toArray()['hydra:member']);
        $this->assertCount(4, $client->request('GET', '/filtered_date_parameters?createdAtFormatted[before]=32/03/2024')->toArray()['hydra:member']);
    }

    /**
     * @throws \Throwable
     * @throws MongoDBException
     */
    private function loadFixtures(string $entityClass): void
    {
        $manager = $this->getManager();

        $dates = [
            new \DateTimeImmutable('2024-01-01'),
            new \DateTimeImmutable('2024-06-15'),
            new \DateTimeImmutable('2024-12-25'),
            null,
        ];

        foreach ($dates as $createdAtValue) {
            $entity = new $entityClass(createdAt: $createdAtValue);
            $manager->persist($entity);
        }

        $manager->flush();
    }
}
