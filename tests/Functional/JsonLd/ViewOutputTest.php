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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View\ViewBook;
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
        return [ViewBook::class];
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
}
