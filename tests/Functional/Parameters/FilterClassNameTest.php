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
use ApiPlatform\Tests\Fixtures\TestBundle\Document\FilterClassName as DocumentFilterClassName;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\FilterClassName;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class FilterClassNameTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [FilterClassName::class];
    }

    /**
     * @param list<string> $expectedNames
     */
    #[DataProvider('provideQueries')]
    public function testFilterDeclaredWithItsClassName(string $query, array $expectedNames): void
    {
        $resource = $this->isMongoDB() ? DocumentFilterClassName::class : FilterClassName::class;
        $this->recreateSchema([$resource]);

        $manager = $this->getManager();
        foreach (['red fox', 'blue fox', 'red panda'] as $name) {
            $manager->persist(new $resource($name));
        }
        $manager->flush();

        $response = self::createClient()->request('GET', 'filter_class_names?'.$query);

        $this->assertResponseIsSuccessful();
        $this->assertSame($expectedNames, array_column($response->toArray()['hydra:member'], 'name'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideQueries(): iterable
    {
        yield 'ExactFilter' => ['name=blue fox', ['blue fox']];
        yield 'PartialSearchFilter' => ['contains=ed', ['red fox', 'red panda']];
        yield 'StartSearchFilter' => ['starts=red p', ['red panda']];
        yield 'EndSearchFilter' => ['ends=fox', ['red fox', 'blue fox']];
        yield 'WordStartSearchFilter' => ['word=pan', ['red panda']];
        yield 'SortFilter' => ['sort=asc', ['blue fox', 'red fox', 'red panda']];
    }
}
