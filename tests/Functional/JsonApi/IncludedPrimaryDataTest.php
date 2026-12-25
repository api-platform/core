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

namespace ApiPlatform\Tests\Functional\JsonApi;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi\TreeCategory;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class IncludedPrimaryDataTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [TreeCategory::class];
    }

    public function testResourcesOfTheCollectionAreNotIncluded(): void
    {
        $response = self::createClient()->request('GET', '/jsonapi_tree_categories?include=parent', [
            'headers' => ['Accept' => 'application/vnd.api+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $body = $response->toArray();
        $this->assertCount(5, $body['data']);
        $this->assertSame(
            ['data' => ['type' => 'JsonApiTreeCategory', 'id' => '/jsonapi_tree_categories/2']],
            $body['data'][2]['relationships']['parent'],
        );
        $this->assertSame(['/jsonapi_tree_categories/9'], array_column($body['included'], 'id'));
    }
}
