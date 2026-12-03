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

namespace ApiPlatform\Tests\Functional;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SinglePassOutput\SinglePassAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SinglePassOutput\SinglePassBook;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class SinglePassOutputTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    private const GENID = '~^/\.well-known/genid/[0-9a-f]+$~';

    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [SinglePassBook::class, SinglePassAuthor::class];
    }

    public function testJsonLd(): void
    {
        $item = $this->get('/single_pass_books/1', 'application/ld+json');
        $this->assertMatchesRegularExpression(self::GENID, $item['@id']);
        unset($item['@id']);
        $this->assertSame(['@context' => '/contexts/SinglePassBookOutput', '@type' => 'SinglePassBookOutput', 'id' => 1, 'title' => 'Dune'], $item);

        $collection = $this->get('/single_pass_books', 'application/ld+json');
        foreach ($collection['hydra:member'] as $i => $member) {
            $this->assertMatchesRegularExpression(self::GENID, $member['@id']);
            unset($collection['hydra:member'][$i]['@id']);
        }
        $this->assertSame([
            '@context' => '/contexts/SinglePassBook',
            '@id' => '/single_pass_books',
            '@type' => 'hydra:Collection',
            'hydra:totalItems' => 2,
            'hydra:member' => [
                ['@type' => 'SinglePassBookOutput', 'id' => 1, 'title' => 'Dune'],
                ['@type' => 'SinglePassBookOutput', 'id' => 2, 'title' => 'Hyperion'],
            ],
        ], $collection);
    }

    public function testJsonLdNonCollectedOutputWithItemUriTemplate(): void
    {
        $this->assertSame(
            ['@context' => '/contexts/SinglePassBook', '@id' => '/single_pass_books/1', '@type' => 'SinglePassBook', 'id' => 1, 'name' => 'Frank Herbert'],
            $this->post('/single_pass_book_authors', 'application/ld+json'),
        );

        $this->assertSame(
            [
                '@context' => ['@vocab' => 'http://localhost/docs.jsonld#', 'hydra' => 'http://www.w3.org/ns/hydra/core#', 'title' => 'SinglePassBookSummaryImpl/title'],
                '@type' => 'SinglePassBookSummaryImpl',
                'title' => 'Dune',
                'id' => 1,
            ],
            $this->post('/single_pass_book_summaries', 'application/ld+json'),
        );
    }

    public function testJsonLdCollectedOutputWithItemUriTemplate(): void
    {
        $this->assertSame(
            ['@context' => '/contexts/SinglePassBook', '@id' => '/single_pass_books/1', '@type' => 'SinglePassBook', 'id' => 1, 'title' => 'Dune'],
            $this->post('/single_pass_book_outputs', 'application/ld+json'),
        );
    }

    public function testHal(): void
    {
        $item = $this->get('/single_pass_books/1', 'application/hal+json');
        $this->assertMatchesRegularExpression(self::GENID, $item['_links']['self']['href']);
        unset($item['_links']);
        $this->assertSame(['id' => 1, 'title' => 'Dune'], $item);

        $collection = $this->get('/single_pass_books', 'application/hal+json');
        foreach ($collection['_embedded']['item'] as $i => $member) {
            $this->assertMatchesRegularExpression(self::GENID, $member['_links']['self']['href']);
            $this->assertSame($member['_links']['self']['href'], $collection['_links']['item'][$i]['href']);
            unset($collection['_embedded']['item'][$i]['_links']);
        }
        unset($collection['_links']['item']);
        $this->assertSame([
            '_links' => ['self' => ['href' => '/single_pass_books']],
            'totalItems' => 2,
            '_embedded' => ['item' => [['id' => 1, 'title' => 'Dune'], ['id' => 2, 'title' => 'Hyperion']]],
        ], $collection);

        $this->assertSame(
            ['_links' => ['self' => ['href' => '/single_pass_books/1']], 'id' => 1, 'name' => 'Frank Herbert'],
            $this->post('/single_pass_book_authors', 'application/hal+json'),
        );
    }

    public function testJsonApi(): void
    {
        $item = $this->get('/single_pass_books/1', 'application/vnd.api+json');
        $this->assertMatchesRegularExpression(self::GENID, $item['data']['id']);
        unset($item['data']['id']);
        $this->assertSame(['data' => ['type' => 'SinglePassBookOutput', 'attributes' => ['_id' => 1, 'title' => 'Dune']]], $item);

        $collection = $this->get('/single_pass_books', 'application/vnd.api+json');
        foreach ($collection['data'] as $i => $member) {
            $this->assertMatchesRegularExpression(self::GENID, $member['id']);
            unset($collection['data'][$i]['id']);
        }
        $this->assertSame([
            'links' => ['self' => '/single_pass_books'],
            'meta' => ['totalItems' => 2],
            'data' => [
                ['type' => 'SinglePassBookOutput', 'attributes' => ['_id' => 1, 'title' => 'Dune']],
                ['type' => 'SinglePassBookOutput', 'attributes' => ['_id' => 2, 'title' => 'Hyperion']],
            ],
        ], $collection);

        $this->assertSame(
            ['data' => ['id' => '/single_pass_books/1', 'type' => 'SinglePassBook', 'attributes' => ['_id' => 1, 'name' => 'Frank Herbert']]],
            $this->post('/single_pass_book_authors', 'application/vnd.api+json'),
        );
    }

    public function testJson(): void
    {
        $this->assertSame(['id' => 1, 'title' => 'Dune'], $this->get('/single_pass_books/1', 'application/json'));
        $this->assertSame(['format' => 'epub', 'id' => 1], $this->get('/single_pass_media/1', 'application/json'));
    }

    public function testGraphQl(): void
    {
        $response = self::createClient()->request('POST', '/graphql', ['json' => [
            'query' => '{ singlePassBook(id: "/single_pass_books/1") { id _id title } }',
        ]]);

        $this->assertResponseIsSuccessful();
        $this->assertSame(['data' => ['singlePassBook' => ['id' => '/single_pass_books/1', '_id' => 1, 'title' => 'Dune']]], $response->toArray(false));
    }

    public function testGraphQlEmbeddedResourceHasItsOwnIdentifiers(): void
    {
        $response = self::createClient()->request('POST', '/graphql', ['json' => [
            'query' => '{ detailsSinglePassBookDetails(id: "/single_pass_books/1") { id title author { id name } } }',
        ]]);

        $this->assertResponseIsSuccessful();
        $this->assertSame(['data' => ['detailsSinglePassBookDetails' => ['id' => '/single_pass_books/1', 'title' => 'Dune', 'author' => ['id' => '/single_pass_authors/7', 'name' => 'Frank Herbert']]]], $response->toArray(false));
    }

    private function get(string $uri, string $accept): array
    {
        $response = self::createClient()->request('GET', $uri, ['headers' => ['Accept' => $accept]]);
        $this->assertResponseIsSuccessful();

        return $response->toArray(false);
    }

    private function post(string $uri, string $accept): array
    {
        $response = self::createClient()->request('POST', $uri, ['headers' => ['Accept' => $accept, 'Content-Type' => 'application/ld+json'], 'body' => '{}']);
        $this->assertResponseStatusCodeSame(201);

        return $response->toArray(false);
    }
}
