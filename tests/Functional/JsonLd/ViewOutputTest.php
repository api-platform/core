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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View\ContractBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View\OrphanCanonicalBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View\ViewAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View\ViewBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View\ViewShelf;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View\ViewShelfBook;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class ViewOutputTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [ViewBook::class, ContractBook::class, OrphanCanonicalBook::class, ViewAuthor::class, ViewShelf::class, ViewShelfBook::class];
    }

    public function testViewHasTheIdAndTypeOfItsResource(): void
    {
        $client = self::createClient();
        $response = $client->request('GET', '/view_books/1/summary', ['headers' => ['Accept' => 'application/ld+json']]);
        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertSame('/view_books/1', $data['@id']);
        $this->assertSame('ViewBook', $data['@type']);
        $this->assertSame('Dune', $data['title']);

        $docs = $client->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray();
        $ids = array_column($docs['hydra:supportedClass'], '@id');
        $this->assertContains('#ViewBook', $ids);
        $this->assertNotContains('#ViewBookSummary', $ids);
    }

    public function testViewHasTheTypeOfItsResourceInJsonApi(): void
    {
        $response = self::createClient()->request('GET', '/view_books/1/summary', ['headers' => ['Accept' => 'application/vnd.api+json']]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('ViewBook', $response->toArray()['data']['type']);
    }

    public function testViewContextDefinesEveryTermTheViewEmits(): void
    {
        $client = self::createClient();
        $data = $client->request('GET', '/view_books/1/summary', ['headers' => ['Accept' => 'application/ld+json']])->toArray();
        $this->assertSame('/contexts/ViewBook', $data['@context']);
        $this->assertArrayHasKey('excerpt', $data);

        $context = $client->request('GET', '/contexts/ViewBook', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['@context'];
        foreach (array_keys($data) as $term) {
            if (!str_starts_with($term, '@')) {
                $this->assertArrayHasKey($term, $context);
            }
        }
    }

    public function testResourceDocumentsEachViewPropertyOnce(): void
    {
        $docs = self::createClient()->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray();
        $viewBook = $docs['hydra:supportedClass'][array_search('#ViewBook', array_column($docs['hydra:supportedClass'], '@id'), true)];
        $titles = array_column($viewBook['hydra:supportedProperty'], 'hydra:title');
        $this->assertContains('excerpt', $titles);
        $this->assertSame(array_values(array_unique($titles)), $titles);
    }

    public function testCollectionWithAnItemTemplateIsDocumentedAsTheViewItEmits(): void
    {
        $client = self::createClient();
        $member = $client->request('GET', '/view_books', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['hydra:member'][0];
        $this->assertSame('/view_books/1', $member['@id']);
        $this->assertSame('ViewBook', $member['@type']);

        $docs = $client->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray();
        $ids = array_column($docs['hydra:supportedClass'], '@id');
        $this->assertNotContains('#ViewBookListItem', $ids);
        $viewBook = $docs['hydra:supportedClass'][array_search('#ViewBook', $ids, true)];
        $this->assertContains('label', array_column($viewBook['hydra:supportedProperty'], 'hydra:title'));
    }

    public function testOutputThatIsNotAViewIsWhatTheOperationReturns(): void
    {
        $classes = self::createClient()->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['hydra:supportedClass'];
        $ids = array_column($classes, '@id');
        $this->assertContains('#ContractBookReport', $ids);
        $this->assertNotContains('#BookContract', $ids);
        $contractBook = $classes[array_search('#ContractBook', $ids, true)];
        $this->assertEqualsCanonicalizing(['ContractBook', 'ContractBookReport'], array_column($contractBook['hydra:supportedOperation'], 'returns'));
    }

    public function testViewWithAnUnresolvableCanonicalTemplateKeepsItsOwnType(): void
    {
        $client = self::createClient();
        $jsonLd = $client->request('GET', '/orphan_canonical_books/1/summary', ['headers' => ['Accept' => 'application/ld+json']]);
        $this->assertResponseStatusCodeSame(200);
        $jsonApi = $client->request('GET', '/orphan_canonical_books/1/summary', ['headers' => ['Accept' => 'application/vnd.api+json']]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('OrphanCanonicalBookSummary', $jsonLd->toArray()['@type']);
        $this->assertSame('OrphanCanonicalBookSummary', $jsonApi->toArray()['data']['type']);

        $classes = $client->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['hydra:supportedClass'];
        $ids = array_column($classes, '@id');
        $this->assertContains('#OrphanCanonicalBookSummary', $ids);
        $orphanCanonicalBook = $classes[array_search('#OrphanCanonicalBook', $ids, true)];
        $this->assertSame(['OrphanCanonicalBookSummary'], array_column($orphanCanonicalBook['hydra:supportedOperation'], 'returns'));
    }

    public function testOutputDoesNotInheritTheCanonicalTemplateOfTheResource(): void
    {
        $client = self::createClient();
        $response = $client->request('GET', '/view_books/1/report', ['headers' => ['Accept' => 'application/ld+json']]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('ViewBookReport', $response->toArray()['@type']);

        $classes = $client->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['hydra:supportedClass'];
        $ids = array_column($classes, '@id');
        $this->assertContains('#ViewBookReport', $ids);
        $viewBook = $classes[array_search('#ViewBook', $ids, true)];
        $this->assertContains('ViewBookReport', array_column($viewBook['hydra:supportedOperation'], 'returns'));
        $this->assertNotContains('pages', array_column($viewBook['hydra:supportedProperty'], 'hydra:title'));
    }

    public function testCollectionViewOfAnotherResourceIsDocumentedOnThatResource(): void
    {
        $client = self::createClient();
        $member = $client->request('GET', '/view_author_book_cards', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['hydra:member'][0];
        $this->assertSame('/view_books/1', $member['@id']);
        $this->assertSame('ViewBook', $member['@type']);

        $classes = $client->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['hydra:supportedClass'];
        $ids = array_column($classes, '@id');
        $this->assertNotContains('#ViewBookCard', $ids);
        $this->assertContains('cardTitle', array_column($classes[array_search('#ViewBook', $ids, true)]['hydra:supportedProperty'], 'hydra:title'));
        $this->assertNotContains('cardTitle', array_column($classes[array_search('#ViewAuthor', $ids, true)]['hydra:supportedProperty'], 'hydra:title'));

        $context = $client->request('GET', '/contexts/ViewBook', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['@context'];
        $this->assertArrayHasKey('cardTitle', $context);
    }

    public function testJsonApiIncludedToManyRelationKeepsItsOwnType(): void
    {
        $response = self::createClient()->request('POST', '/view_shelves?include=books', ['headers' => ['Accept' => 'application/vnd.api+json', 'Content-Type' => 'application/vnd.api+json']]);
        $this->assertResponseStatusCodeSame(201);
        $included = $response->toArray()['included'];
        $this->assertSame(['ViewShelfBook'], array_column($included, 'type'));
        $this->assertSame(['/view_shelf_books/7'], array_column($included, 'id'));
    }

    public function testPatchViewHasTheIdAndTypeOfItsResource(): void
    {
        $client = self::createClient();
        $response = $client->request('PATCH', '/view_books/1', [
            'headers' => ['Accept' => 'application/ld+json', 'Content-Type' => 'application/merge-patch+json'],
            'json' => ['title' => 'Children of Dune'],
        ]);
        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertSame('/view_books/1', $data['@id']);
        $this->assertSame('ViewBook', $data['@type']);
        $this->assertSame('Children of Dune', $data['title']);

        $classes = $client->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']])->toArray()['hydra:supportedClass'];
        $viewBook = $classes[array_search('#ViewBook', array_column($classes, '@id'), true)];
        foreach ($viewBook['hydra:supportedOperation'] as $operation) {
            if ('PATCH' === $operation['hydra:method']) {
                $this->assertSame('ViewBook', $operation['returns']);
            }
        }
        $this->assertContains('PATCH', array_column($viewBook['hydra:supportedOperation'], 'hydra:method'));
    }
}
