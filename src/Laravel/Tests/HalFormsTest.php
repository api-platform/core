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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use Workbench\App\Models\Ticket;

class HalFormsTest extends TestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        tap($app['config'], static function (Repository $config): void {
            $config->set('api-platform.formats', ['halforms' => ['application/prs.hal-forms+json']]);
            $config->set('api-platform.docs_formats', ['jsonld' => ['application/ld+json']]);
            $config->set('app.debug', true);
        });
    }

    public function testGetItemTemplates(): void
    {
        $ticket = Ticket::create(['title' => 'Broken']);

        $response = $this->get('/api/tickets/'.$ticket->getKey(), ['accept' => 'application/prs.hal-forms+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/prs.hal-forms+json');

        $json = $response->json();
        $this->assertSame(['patch', 'delete'], array_keys($json['_templates']));
        $this->assertSame('PATCH', $json['_templates']['patch']['method']);
        $this->assertSame(['method' => 'DELETE'], $json['_templates']['delete']);
    }
}
