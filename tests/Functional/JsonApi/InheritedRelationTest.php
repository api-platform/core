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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi\InheritedRelated;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi\InheritedRelationOwner;
use ApiPlatform\Tests\SetupClassResourcesTrait;

/**
 * A relation can be typed with a class that is not a resource itself but extends one.
 */
final class InheritedRelationTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [InheritedRelated::class, InheritedRelationOwner::class];
    }

    public function testRelationToSubclassOfResource(): void
    {
        $response = self::createClient()->request('GET', '/jsonapi_inherited_relation_owners/1', [
            'headers' => ['Accept' => 'application/vnd.api+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $first = ['type' => 'JsonApiInheritedRelated', 'id' => '/jsonapi_inherited_related/1'];
        $relationships = $response->toArray()['data']['relationships'];
        $this->assertSame(['data' => $first], $relationships['child']);
        $this->assertSame(['data' => [$first, ['type' => 'JsonApiInheritedRelated', 'id' => '/jsonapi_inherited_related/2']]], $relationships['children']);
    }

    public function testIncludeSubclassOfResource(): void
    {
        $response = self::createClient()->request('GET', '/jsonapi_inherited_relation_owners/1?include=children', [
            'headers' => ['Accept' => 'application/vnd.api+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $included = $response->toArray()['included'];
        $this->assertSame(['JsonApiInheritedRelated', 'JsonApiInheritedRelated'], array_column($included, 'type'));
        $this->assertSame(['related', 'related'], array_column(array_column($included, 'attributes'), 'name'));
    }
}
