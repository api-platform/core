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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use Workbench\Database\Factories\AuthorFactory;
use Workbench\Database\Factories\BookFactory;

class JsonApiFlatPaginationTest extends TestCase
{
    use ApiTestAssertionsTrait;
    use RefreshDatabase;
    use WithWorkbench;

    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        tap($app['config'], static function (Repository $config): void {
            $config->set('api-platform.formats', ['jsonapi' => ['application/vnd.api+json']]);
            $config->set('api-platform.docs_formats', ['jsonapi' => ['application/vnd.api+json']]);
            $config->set('api-platform.resources', [app_path('Models'), app_path('ApiResource')]);
            $config->set('api-platform.defaults', [
                'route_prefix' => '/api',
                'pagination_client_items_per_page' => true,
            ]);
            $config->set('api-platform.pagination.items_per_page_parameter_name', 'limit');
            $config->set('app.debug', true);
        });
    }

    public function testNextLinkKeepsFlatItemsPerPage(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();

        $response = $this->get('/api/books?page=2&limit=2', ['accept' => ['application/vnd.api+json']]);
        $response->assertStatus(200);
        $next = $response->json('links.next');
        $this->assertSame('/api/books?limit=2&page%5Bpage%5D=3', $next);

        $response = $this->get($next, ['accept' => ['application/vnd.api+json']]);
        $response->assertStatus(200);
        $response->assertJsonFragment(['meta' => ['totalItems' => 10, 'itemsPerPage' => 2, 'currentPage' => 3]]);
        $response->assertJsonCount(2, 'data');
    }
}
