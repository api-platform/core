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

use ApiPlatform\Laravel\Test\ApiTestAssertionsTrait;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;

class UploadedFileDenormalizationTest extends TestCase
{
    use ApiTestAssertionsTrait;
    use WithWorkbench;

    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        tap($app['config'], static function (Repository $config): void {
            $config->set('app.debug', true);
            $config->set('api-platform.resources', [app_path('Models'), app_path('ApiResource')]);
        });
    }

    public function testJsonBodyCannotBuildUploadedFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'probe');
        $this->assertIsString($path);

        try {
            $response = $this->postJson(
                '/api/uploaded_file_probes',
                ['file' => ['path' => $path, 'originalName' => 'a.png']],
                ['Accept' => 'application/ld+json']
            );

            $this->assertNotSame(201, $response->getStatusCode(), (string) $response->getContent());
            $this->assertStringNotContainsString($path, (string) $response->getContent());
        } finally {
            @unlink($path);
        }
    }
}
