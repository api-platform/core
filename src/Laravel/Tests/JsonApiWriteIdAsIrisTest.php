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
use Workbench\App\Models\Author;
use Workbench\Database\Factories\AuthorFactory;

class JsonApiWriteIdAsIrisTest extends TestCase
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
            $config->set('api-platform.jsonapi', ['use_iri_as_id' => false, 'write_id_as_iris' => true]);
            $config->set('api-platform.defaults', ['route_prefix' => '/api']);
            $config->set('app.debug', true);
        });
    }

    public function testRelationshipAcceptsAnIri(): void
    {
        AuthorFactory::new()->create();

        $this->postJson('/api/books', [
            'data' => [
                'type' => 'Book',
                'attributes' => ['name' => 'Don Quichotte', 'isbn' => '9781234567897'],
                'relationships' => ['author' => ['data' => ['type' => 'Author', 'id' => $this->getIriFromResource(Author::first())]]],
            ],
        ], [
            'accept' => 'application/vnd.api+json',
            'content_type' => 'application/vnd.api+json',
        ])->assertStatus(201);
    }
}
