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
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\IriFilterInverseOneToOne\FilteredDummy;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\IriFilterInverseOneToOne\InverseSideDummy;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\IriFilterInverseOneToOne\OwningSideDummy;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\IriFilterInverseOneToOne\UuidOwningSideDummy;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * IriFilter on the inverse side of a OneToOne association.
 */
final class IriFilterInverseOneToOneTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [
            FilteredDummy::class,
            OwningSideDummy::class,
            InverseSideDummy::class,
            UuidOwningSideDummy::class,
        ];
    }

    protected function setUp(): void
    {
        if ($this->isMongoDB()) {
            $this->markTestSkipped('This test covers the ORM IriFilter.');
        }

        $this->recreateSchema($this->getResources());
    }

    /**
     * @return iterable<string, array{string, string, class-string}>
     */
    public static function filteredCollectionProvider(): iterable
    {
        yield 'direct property' => ['/iri_filter_filtered_dummies', 'owningSideDummy', OwningSideDummy::class];
        yield 'nested property' => ['/iri_filter_inverse_side_dummies', 'filteredDummy.owningSideDummy', OwningSideDummy::class];
        yield 'direct property with UUID identifier' => ['/iri_filter_filtered_dummies', 'uuidOwningSideDummy', UuidOwningSideDummy::class];
        yield 'nested property with UUID identifier' => ['/iri_filter_inverse_side_dummies', 'filteredDummy.uuidOwningSideDummy', UuidOwningSideDummy::class];
    }

    /**
     * @param class-string $targetClass
     */
    #[DataProvider('filteredCollectionProvider')]
    public function testSingleValue(string $url, string $parameter, string $targetClass): void
    {
        $iris = $this->loadFixtures()[$targetClass];

        $this->assertNames(['second'], $url.'?'.$parameter.'='.$iris['second']);
    }

    /**
     * @param class-string $targetClass
     */
    #[DataProvider('filteredCollectionProvider')]
    public function testArrayValue(string $url, string $parameter, string $targetClass): void
    {
        if (UuidOwningSideDummy::class === $targetClass) {
            $this->markTestSkipped('IriFilter does not convert arrays of custom identifier types yet, whatever the side of the association.');
        }

        $iris = $this->loadFixtures()[$targetClass];

        $this->assertNames(['first', 'third'], $url.'?'.$parameter.'[]='.$iris['first'].'&'.$parameter.'[]='.$iris['third']);
    }

    /**
     * @param class-string $targetClass
     */
    #[DataProvider('filteredCollectionProvider')]
    public function testUnknownIri(string $url, string $parameter, string $targetClass): void
    {
        $this->loadFixtures();
        $iri = UuidOwningSideDummy::class === $targetClass
            ? '/iri_filter_uuid_owning_side_dummies/0190b1d4-0000-7000-8000-000000000000'
            : '/iri_filter_owning_side_dummies/9999';

        $this->assertNames([], $url.'?'.$parameter.'='.$iri);
    }

    public function testWithoutParameter(): void
    {
        $this->loadFixtures();

        $this->assertNames(['first', 'second', 'third', 'unrelated'], '/iri_filter_filtered_dummies');
    }

    public function testOrFilterKeepsRowsMatchingAnotherCondition(): void
    {
        $iris = $this->loadFixtures()[OwningSideDummy::class];

        $this->assertNames(['second', 'unrelated'], '/iri_filter_filtered_dummies?name=unrelated&orOwningSideDummy='.$iris['second']);
    }

    public function testOrFilterWithArrayValue(): void
    {
        $iris = $this->loadFixtures()[OwningSideDummy::class];

        $this->assertNames(['first', 'third', 'unrelated'], '/iri_filter_filtered_dummies?name=unrelated&orOwningSideDummy[]='.$iris['first'].'&orOwningSideDummy[]='.$iris['third']);
    }

    /**
     * @param list<string> $expected
     */
    private function assertNames(array $expected, string $url): void
    {
        $response = self::createClient()->request('GET', $url);
        $this->assertResponseIsSuccessful();

        $names = array_column($response->toArray()['hydra:member'], 'name');
        sort($names);

        $this->assertSame($expected, $names);
    }

    /**
     * Each FilteredDummy shares its name with the InverseSideDummy it owns.
     *
     * @return array<class-string, array<string, string>> the target IRIs, indexed by class and name
     */
    private function loadFixtures(): array
    {
        $manager = $this->getManager();
        $targets = [];

        foreach (['first', 'second', 'third'] as $name) {
            $inverseSideDummy = new InverseSideDummy();
            $inverseSideDummy->name = $name;

            $filteredDummy = new FilteredDummy();
            $filteredDummy->name = $name;
            $filteredDummy->inverseSideDummy = $inverseSideDummy;

            $owningSideDummy = new OwningSideDummy();
            $owningSideDummy->filteredDummy = $filteredDummy;

            $uuidOwningSideDummy = new UuidOwningSideDummy();
            $uuidOwningSideDummy->filteredDummy = $filteredDummy;

            $manager->persist($inverseSideDummy);
            $manager->persist($filteredDummy);
            $manager->persist($owningSideDummy);
            $manager->persist($uuidOwningSideDummy);

            $targets[$name] = [$owningSideDummy, $uuidOwningSideDummy];
        }

        // Has no inverse association at all: only an OrFilter condition on another property can match it.
        $unrelated = new FilteredDummy();
        $unrelated->name = 'unrelated';
        $manager->persist($unrelated);

        $manager->flush();

        $iris = [];
        foreach ($targets as $name => [$owningSideDummy, $uuidOwningSideDummy]) {
            $iris[OwningSideDummy::class][$name] = '/iri_filter_owning_side_dummies/'.$owningSideDummy->id;
            $iris[UuidOwningSideDummy::class][$name] = '/iri_filter_uuid_owning_side_dummies/'.$uuidOwningSideDummy->id;
        }

        return $iris;
    }
}
