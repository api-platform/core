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

use function Orchestra\Testbench\workbench_path;

class PolymorphicOutputTest extends TestCase
{
    use WithWorkbench;

    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        tap($app['config'], static function (Repository $config): void {
            $config->set('api-platform.resources', [workbench_path('app/PolymorphicOutput')]);
        });
    }

    public function testAbstractOutputClassDoesNotBreakMetadataCreation(): void
    {
        $response = $this->get('/api/polymorphic_animals/1', ['accept' => 'application/ld+json']);

        $response->assertStatus(200);
        $this->assertSame('Rex', $response->json('name'));
    }
}
