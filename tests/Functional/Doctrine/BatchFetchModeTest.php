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
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchEmployee;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchItem;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchManager;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchOwner;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchPerson;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;

final class BatchFetchModeTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [BatchFetchOwner::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->isMongoDB()) {
            $this->markTestSkipped('Batch fetch mode is ORM only.');
        }

        $this->recreateSchema([BatchFetchOwner::class, BatchFetchItem::class, BatchFetchPerson::class, BatchFetchEmployee::class, BatchFetchManager::class]);
        $this->createOwners();
    }

    public function testBatchFetchLoadsCollectionsInOneQuery(): void
    {
        $client = self::createClient();
        $debugDataHolder = static::getContainer()->get('doctrine.debug_data_holder');
        $this->assertInstanceOf(DebugDataHolder::class, $debugDataHolder);
        $debugDataHolder->reset();

        $response = $client->request('GET', '/batch_fetch_owners', ['headers' => ['Accept' => 'application/ld+json']]);

        $this->assertResponseIsSuccessful();
        $members = $response->toArray()['hydra:member'];
        $this->assertCount(3, $members);
        foreach ($members as $member) {
            $this->assertStringStartsWith('manager-', $member['manager']['name']);
            $this->assertCount(2, $member['items']);
            $this->assertSame('a', $member['items'][0]['name']);
            $this->assertSame('b', $member['items'][1]['name']);
            $this->assertStringStartsWith('employee-', $member['items'][0]['person']['name']);
            $this->assertStringStartsWith('badge-', $member['items'][0]['person']['badge']);
        }

        $this->assertCount(4, $debugDataHolder->getData()['default'] ?? []);
    }

    public function testBatchFetchKeepsCollectionsCompleteWithFilter(): void
    {
        $response = self::createClient()->request('GET', '/batch_fetch_owners?items.name=a', ['headers' => ['Accept' => 'application/ld+json']]);

        $this->assertResponseIsSuccessful();
        $members = $response->toArray()['hydra:member'];
        $this->assertCount(3, $members);
        foreach ($members as $member) {
            $this->assertSame(['a', 'b'], array_column($member['items'], 'name'));
        }
    }

    private function createOwners(): void
    {
        $entityManager = $this->getManager();

        for ($i = 1; $i <= 3; ++$i) {
            $manager = new BatchFetchManager();
            $manager->name = 'manager-'.$i;
            $entityManager->persist($manager);

            $owner = new BatchFetchOwner();
            $owner->manager = $manager;
            $entityManager->persist($owner);
            foreach (['b', 'a'] as $name) {
                $employee = new BatchFetchEmployee();
                $employee->name = \sprintf('employee-%d-%s', $i, $name);
                $employee->badge = \sprintf('badge-%d-%s', $i, $name);
                $entityManager->persist($employee);

                $item = new BatchFetchItem();
                $item->name = $name;
                $item->owner = $owner;
                $item->person = $employee;
                $entityManager->persist($item);
            }
        }

        $entityManager->flush();
        $entityManager->clear();
    }
}
