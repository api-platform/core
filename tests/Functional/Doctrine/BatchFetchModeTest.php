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
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchItem;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchManager;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchOwner;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\BatchFetchReviewer;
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
        return [BatchFetchOwner::class, BatchFetchManager::class, BatchFetchReviewer::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->isMongoDB()) {
            $this->markTestSkipped('Batch fetch mode is ORM only.');
        }

        $this->recreateSchema([BatchFetchOwner::class, BatchFetchItem::class, BatchFetchManager::class, BatchFetchReviewer::class]);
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
            $this->assertStringStartsWith('/batch_fetch_reviewers/', $member['reviewer']);
            $this->assertCount(2, $member['items']);
            $this->assertSame('a', $member['items'][0]['name']);
            $this->assertSame('b', $member['items'][1]['name']);
        }

        $this->assertSame(1, $this->countQueries($debugDataHolder, 'BatchFetchItem'));
        $this->assertSame(1, $this->countQueries($debugDataHolder, 'BatchFetchManager'));
    }

    public function testBatchFetchDoesNotInitializeIriOnlyRelations(): void
    {
        $client = self::createClient();
        $debugDataHolder = static::getContainer()->get('doctrine.debug_data_holder');
        $this->assertInstanceOf(DebugDataHolder::class, $debugDataHolder);
        $debugDataHolder->reset();

        $response = $client->request('GET', '/batch_fetch_owners', ['headers' => ['Accept' => 'application/ld+json']]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(3, $response->toArray()['hydra:member']);
        $this->assertSame(0, $this->countQueries($debugDataHolder, 'BatchFetchReviewer'));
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

    private function countQueries(DebugDataHolder $debugDataHolder, string $table): int
    {
        $count = 0;
        foreach ($debugDataHolder->getData()['default'] ?? [] as $query) {
            if (str_contains($query['sql'], $table)) {
                ++$count;
            }
        }

        return $count;
    }

    private function createOwners(): void
    {
        $entityManager = $this->getManager();

        for ($i = 1; $i <= 3; ++$i) {
            $manager = new BatchFetchManager();
            $manager->name = 'manager-'.$i;
            $entityManager->persist($manager);

            $reviewer = new BatchFetchReviewer();
            $entityManager->persist($reviewer);

            $owner = new BatchFetchOwner();
            $owner->manager = $manager;
            $owner->reviewer = $reviewer;
            $entityManager->persist($owner);
            foreach (['b', 'a'] as $name) {
                $item = new BatchFetchItem();
                $item->name = $name;
                $item->owner = $owner;
                $entityManager->persist($item);
            }
        }

        $entityManager->flush();
        $entityManager->clear();
    }
}
