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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\PotentialAction\ActionableBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\PotentialAction\ActionableBookNote;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class HalFormsTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [ActionableBook::class, ActionableBookNote::class];
    }

    public function testItemTemplates(): void
    {
        $response = self::createClient()->request('GET', '/actionable_books/1', ['headers' => ['Accept' => 'application/prs.hal-forms+json']]);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/prs.hal-forms+json');

        $templates = $response->toArray()['_templates'];
        $this->assertSame(['post', 'ArchiveAction', 'patch', 'delete', 'ReviseAction'], array_keys($templates));

        $this->assertSame('POST', $templates['post']['method']);
        $this->assertSame('/actionable_books/1/reviews', $templates['post']['target']);
        $this->assertSame('application/json', $templates['post']['contentType']);

        $this->assertSame('POST', $templates['ArchiveAction']['method']);
        $this->assertSame('/actionable_books/1/archive', $templates['ArchiveAction']['target']);
        $this->assertSame([['name' => 'reason', 'required' => true]], $templates['ArchiveAction']['properties']);
        $this->assertSame('Archive the book', $templates['ArchiveAction']['title']);
        $this->assertSame('Edit the book', $templates['patch']['title']);
        $this->assertArrayNotHasKey('title', $templates['delete']);

        $this->assertSame('PATCH', $templates['patch']['method']);
        $this->assertArrayNotHasKey('target', $templates['patch']);
        $this->assertSame('application/merge-patch+json', $templates['patch']['contentType']);
        $this->assertContains(['name' => 'title'], $templates['patch']['properties']);

        $this->assertSame(['method' => 'DELETE'], $templates['delete']);
    }

    public function testCollectionTemplates(): void
    {
        $response = self::createClient()->request('GET', '/actionable_books', ['headers' => ['Accept' => 'application/prs.hal-forms+json']]);
        $this->assertResponseIsSuccessful();

        $data = $response->toArray();
        $this->assertSame('POST', $data['_templates']['post']['method']);
        $this->assertArrayNotHasKey('target', $data['_templates']['post']);

        $itemTemplates = $data['_embedded']['item'][0]['_templates'];
        $this->assertArrayHasKey('patch', $itemTemplates);
        $this->assertArrayHasKey('delete', $itemTemplates);
    }

    public function testPlainHalHasNoTemplates(): void
    {
        $response = self::createClient()->request('GET', '/actionable_books/1', ['headers' => ['Accept' => 'application/hal+json']]);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/hal+json');
        $this->assertArrayNotHasKey('_templates', $response->toArray());
    }
}
