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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\DummyGetPostDeleteOperation;
use ApiPlatform\Tests\SetupClassResourcesTrait;

class LinkedDataPlatformTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [DummyGetPostDeleteOperation::class];
    }

    public function testAllowHeadersForResourceCollectionReflectsAllowedMethods(): void
    {
        $client = static::createClient();
        $client->request('GET', '/dummy_get_post_delete_operations', [
            'headers' => [
                'Content-Type' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseHeaderSame('allow', 'OPTIONS, HEAD, GET, POST');

        $client = static::createClient();
        $client->request('GET', '/dummy_get_post_delete_operations/1', [
            'headers' => [
                'Content-Type' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseHeaderSame('allow', 'OPTIONS, HEAD, GET, DELETE');
    }

    public function testAcceptPostHeaderForResourceWithPostReflectsAllowedTypes(): void
    {
        $client = static::createClient();
        $client->request('GET', '/dummy_get_post_delete_operations', [
            'headers' => [
                'Content-Type' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseHeaderSame('accept-post', 'application/ld+json, application/hal+json, application/prs.hal-forms+json, application/vnd.api+json, application/xml, text/xml, application/json, text/html, application/graphql, multipart/form-data');
    }

    public function testAcceptPostHeaderDoesNotExistForResourceWithoutPost(): void
    {
        $client = static::createClient();
        $client->request('GET', '/dummy_get_post_delete_operations/1', [
            'headers' => [
                'Content-Type' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseNotHasHeader('accept-post');
    }
}
