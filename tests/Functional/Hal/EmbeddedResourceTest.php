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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\Hal\EmbeddedCategory;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class EmbeddedResourceTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [EmbeddedCategory::class];
    }

    public function testEmbeddedResourcesAreNormalizedOnce(): void
    {
        self::createClient()->request('GET', '/hal_embedded_categories/4', [
            'headers' => ['Accept' => 'application/hal+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $category = [
            '_links' => ['self' => ['href' => '/hal_embedded_categories/1']],
            'id' => 1,
            'reads' => 1,
        ];
        foreach ([2, 3, 4] as $id) {
            $category = [
                '_links' => [
                    'self' => ['href' => '/hal_embedded_categories/'.$id],
                    'parent' => ['href' => '/hal_embedded_categories/'.($id - 1)],
                ],
                '_embedded' => ['parent' => $category],
                'id' => $id,
                'reads' => 1,
            ];
        }
        $this->assertJsonEquals($category);
    }
}
