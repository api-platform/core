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

namespace ApiPlatform\Tests\Functional\JsonLd;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\CollectedOutput\CollectedOutputBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\CollectedOutput\CollectedOutputLibrary;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\CollectedOutput\CollectedOutputReport;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class CollectedOutputTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [CollectedOutputReport::class, CollectedOutputLibrary::class, CollectedOutputBook::class];
    }

    public function testReadOnlyIdOfAnOutputStaysInItsContext(): void
    {
        $response = self::createClient()->request('GET', '/contexts/CollectedReadOnlyIdOutput', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertArrayHasKey('id', $response->toArray()['@context']);
    }

    public function testResourcesInAnOutputCollectionAreEmbedded(): void
    {
        $response = self::createClient()->request('GET', '/collected_output_libraries/1', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['books' => [
            ['@id' => '/collected_output_books/1', 'title' => 'Dune'],
            ['@id' => '/collected_output_books/2', 'title' => 'Hyperion'],
        ]]);
    }
}
