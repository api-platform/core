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
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\CustomDateTypeDummy;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class DateFilterCustomTypeTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [CustomDateTypeDummy::class];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('provideQueries')]
    public function testFilterOnACustomTypeExtendingADateType(string $query, array $expected): void
    {
        if ($this->isMongoDB()) {
            $this->markTestSkipped('Doctrine DBAL types are ORM only.');
        }

        $this->recreateSchema([CustomDateTypeDummy::class]);
        $manager = $this->getManager();
        foreach (['2026-01-01', '2026-01-02', '2026-01-03'] as $date) {
            $manager->persist(new CustomDateTypeDummy(new \DateTimeImmutable($date), new \DateTime($date)));
        }
        $manager->flush();

        $response = self::createClient()->request('GET', '/custom_date_type_dummies?'.$query);

        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, array_column($response->toArray()['hydra:member'], 'id'));
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function provideQueries(): iterable
    {
        yield 'immutable' => ['createdAt[after]=2026-01-02', [2, 3]];
        yield 'mutable' => ['updatedAt[strictly_before]=2026-01-02', [1]];
    }
}
