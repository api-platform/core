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

namespace ApiPlatform\Tests\Functional\Hal;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\Hal\CollectionPagedResource;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\WithParameter;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class SearchLinkTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [WithParameter::class, CollectionPagedResource::class];
    }

    public function testCollectionWithParametersHasTemplatedSearchLink(): void
    {
        $response = self::createClient()->request('GET', '/with_parameters_collection?hydra=1', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['href' => '/with_parameters_collection{?hydra}', 'templated' => true], $response->toArray()['_links']['search']);
    }

    public function testCollectionWithoutParametersHasNoSearchLink(): void
    {
        $response = self::createClient()->request('GET', '/hal_collection_paged', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertArrayNotHasKey('search', $response->toArray()['_links']);
    }
}
