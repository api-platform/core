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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\Hal\SearchLinkAbsoluteUrlResource;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\WithParameter;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use Symfony\Component\HttpFoundation\Request;

final class SearchLinkTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @var string[]
     */
    private array $trustedProxies;
    private int $trustedHeaderSet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trustedProxies = Request::getTrustedProxies();
        $this->trustedHeaderSet = Request::getTrustedHeaderSet();
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies($this->trustedProxies, $this->trustedHeaderSet);
        parent::tearDown();
    }

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [WithParameter::class, CollectionPagedResource::class, SearchLinkAbsoluteUrlResource::class];
    }

    public function testCollectionWithParametersHasTemplatedSearchLink(): void
    {
        $response = self::createClient()->request('GET', '/with_parameters_collection?hydra=1', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['href' => '/with_parameters_collection{?hydra}', 'templated' => true], $response->toArray()['_links']['search']);
    }

    public function testSearchLinkHasTheTrustedForwardedPrefix(): void
    {
        $client = self::createClient();
        Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_PREFIX);

        $response = $client->request('GET', '/with_parameters_collection?hydra=1', [
            'headers' => ['Accept' => 'application/hal+json', 'X-Forwarded-Prefix' => '/api'],
        ]);
        $this->assertResponseIsSuccessful();
        $links = $response->toArray()['_links'];
        $this->assertSame('/api/with_parameters_collection?hydra=1', $links['self']['href']);
        $this->assertSame(['href' => '/api/with_parameters_collection{?hydra}', 'templated' => true], $links['search']);
    }

    public function testSearchLinkUsesTheUrlGenerationStrategy(): void
    {
        $response = self::createClient([], ['base_uri' => 'http://example.com'])->request('GET', '/hal_search_link_absolute_url?name=foo', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);
        $this->assertResponseIsSuccessful();
        $links = $response->toArray()['_links'];
        $this->assertSame('http://example.com/hal_search_link_absolute_url?name=foo', $links['self']['href']);
        $this->assertSame(['href' => 'http://example.com/hal_search_link_absolute_url{?name}', 'templated' => true], $links['search']);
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
