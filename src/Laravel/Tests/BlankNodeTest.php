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

namespace ApiPlatform\Laravel\Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;

class BlankNodeTest extends TestCase
{
    use WithWorkbench;

    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        tap($app['config'], static function (Repository $config): void {
            $config->set('api-platform.resources', [app_path('ApiResource')]);
        });
    }

    public function testBlankNodeRelationIsEmbeddedWithoutId(): void
    {
        $response = $this->get('/api/cushioned_sofas/1', ['accept' => 'application/ld+json']);

        $response->assertStatus(200);
        $this->assertSame('velvet', $response->json('cushion.fabric'));
        $this->assertNull($response->json('cushion.@id'));
    }
}
