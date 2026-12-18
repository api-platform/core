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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi\SparseFieldsetIncludeArticle;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi\SparseFieldsetIncludeAuthor;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class SparseFieldsetParameterProviderIncludeTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [SparseFieldsetIncludeArticle::class, SparseFieldsetIncludeAuthor::class];
    }

    public function testIncludedResourceKeepsItsOwnRequestedFields(): void
    {
        $response = self::createClient()->request(
            'GET',
            '/sparse_fieldset_include_articles/1?include=author&fields[SparseFieldsetIncludeAuthor]=name',
            ['headers' => ['Accept' => 'application/vnd.api+json']],
        );

        $this->assertResponseIsSuccessful();
        $body = $response->toArray();
        $this->assertArrayHasKey('included', $body);
        $this->assertSame(['name' => 'Author #1'], $body['included'][0]['attributes']);
    }

    #[DataProvider('provideMalformedFields')]
    public function testMalformedFieldsIsABadRequest(string $uri): void
    {
        self::createClient()->request('GET', $uri, ['headers' => ['Accept' => 'application/vnd.api+json']]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertJsonContains(['errors' => [['detail' => 'The "fields" query parameter must use the fields[TYPE]=comma-separated list format.']]]);
    }

    public static function provideMalformedFields(): iterable
    {
        yield 'list instead of a type' => ['/sparse_fieldset_include_articles/1?fields[]=title'];
        yield 'list instead of a field string' => ['/sparse_fieldset_include_articles/1?fields[SparseFieldsetIncludeArticle][]=title'];
    }
}
