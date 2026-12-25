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

namespace ApiPlatform\Tests\Functional\Doctrine;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchComposite;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchUuidOwner;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\UuidIriRelation\Bar;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;

final class BatchFetchIdentifierTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [BatchFetchUuidOwner::class, Bar::class];
    }

    protected function setUp(): void
    {
        if ($this->isMongoDB()) {
            $this->markTestSkipped('Batch fetch mode is ORM only.');
        }

        $this->recreateSchema(self::getResources());
    }

    public function testUuidIdentifiers(): void
    {
        $manager = $this->getManager();
        for ($i = 1; $i <= 3; ++$i) {
            $owner = new BatchFetchUuidOwner();
            $owner->mainBar = new Bar();
            $owner->mainBar->title = 'main '.$i;
            $manager->persist($owner->mainBar);
            $bar = new Bar();
            $bar->title = 'bar '.$i;
            $manager->persist($bar);
            $owner->bars->add($bar);
            $manager->persist($owner);
        }
        $manager->flush();
        $manager->clear();

        $client = self::createClient();
        $debugDataHolder = static::getContainer()->get('doctrine.debug_data_holder');
        $this->assertInstanceOf(DebugDataHolder::class, $debugDataHolder);
        $debugDataHolder->reset();

        $response = $client->request('GET', '/batch_fetch_uuid_owners');

        $this->assertResponseIsSuccessful();
        $members = $response->toArray()['hydra:member'];
        $this->assertSame(['main 1', 'main 2', 'main 3'], array_column(array_column($members, 'mainBar'), 'title'));
        $this->assertSame(['bar 1', 'bar 2', 'bar 3'], array_column(array_merge(...array_column($members, 'bars')), 'title'));

        $count = 0;
        foreach ($debugDataHolder->getData()['default'] ?? [] as $query) {
            if (str_contains($query['sql'], 'uuid_iri_relation_bar')) {
                ++$count;
            }
        }
        $this->assertSame(2, $count);
    }

    public function testRelationToCompositeIdentifier(): void
    {
        $manager = $this->getManager();
        $owner = new BatchFetchUuidOwner();
        $owner->composite = new BatchFetchComposite(2026, 1, 'foo');
        $manager->persist($owner->composite);
        $manager->persist($owner);
        $manager->flush();
        $manager->clear();

        self::createClient()->request('GET', '/batch_fetch_uuid_owners');

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['hydra:member' => [['composite' => ['year' => 2026, 'number' => 1, 'name' => 'foo']]]]);
    }
}
