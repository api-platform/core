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

namespace ApiPlatform\Laravel\Tests\Policy;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use Workbench\App\Models\Ticket;

class PotentialActionPolicyTest extends TestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        Gate::guessPolicyNamesUsing(static fn (string $modelClass) => Ticket::class === $modelClass ? TicketUpdateDenyPolicy::class : null);

        tap($app['config'], static function (Repository $config): void {
            $config->set('api-platform.formats', ['jsonld' => ['application/ld+json']]);
            $config->set('api-platform.docs_formats', ['jsonld' => ['application/ld+json']]);
            $config->set('app.debug', true);
        });
    }

    public function testPotentialActionIsHiddenWhenPolicyDenies(): void
    {
        $ticket = Ticket::create(['title' => 'Broken']);

        $response = $this->get('/api/tickets/'.$ticket->getKey(), ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $actions = $response->json()['potentialAction'] ?? [];
        $this->assertNotContains('UpdateAction', array_column($actions, '@type'));
        $this->assertContains('DeleteAction', array_column($actions, '@type'));
    }
}
