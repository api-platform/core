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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use Workbench\App\Models\Author;
use Workbench\App\Models\Book;
use Workbench\Database\Factories\AuthorFactory;
use Workbench\Database\Factories\BookFactory;
use Workbench\Database\Factories\CommentFactory;
use Workbench\Database\Factories\PostFactory;
use Workbench\Database\Factories\SluggableFactory;
use Workbench\Database\Factories\WithAccessorFactory;

class JsonLdTest extends TestCase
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
            $config->set('app.debug', true);
            $config->set('api-platform.resources', [app_path('Models'), app_path('ApiResource')]);
        });
    }

    public function testGetCollection(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $response = $this->get('/api/books', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $response->assertJsonFragment([
            '@context' => '/api/contexts/Book',
            '@id' => '/api/books',
            '@type' => 'Collection',
            'totalItems' => 10,
        ]);
        $response->assertJsonCount(5, 'member');
    }

    /**
     * @param Application $app
     */
    protected function useCustomPaginationParameterNames($app): void
    {
        $app['config']->set('api-platform.pagination.page_parameter_name', 'p');
        $app['config']->set('api-platform.pagination.enabled_parameter_name', 'paginate');
    }

    #[DefineEnvironment('useCustomPaginationParameterNames')]
    public function testCollectionViewUsesThePaginationParameterNames(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $response = $this->get('/api/books?p=2', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);

        $view = $response->json('view');
        $this->assertSame('/api/books?p=2', $view['@id']);
        $this->assertSame('/api/books?p=1', $view['first']);
        $this->assertSame('/api/books?p=1', $view['previous']);
        $this->assertArrayNotHasKey('next', $view);
    }

    #[DefineEnvironment('useCustomPaginationParameterNames')]
    public function testCollectionViewIgnoresThePaginationEnabledParameter(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(3)->create();
        $response = $this->get('/api/books?paginate=true', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);

        $this->assertArrayNotHasKey('view', $response->json());
    }

    public function testGetBook(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $book = Book::first();
        $response = $this->get($this->getIriFromResource($book), ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $response->assertJsonFragment([
            '@context' => '/api/contexts/Book',
            '@id' => $this->getIriFromResource($book),
            '@type' => 'Book',
            'name' => $book->name, // @phpstan-ignore-line
        ]);
    }

    public function testCreateBook(): void
    {
        AuthorFactory::new()->create();
        $author = Author::find(1);
        $response = $this->postJson(
            '/api/books',
            [
                'name' => 'Don Quichotte',
                'author' => $this->getIriFromResource($author),
                'isbn' => fake()->isbn13(),
                'publicationDate' => fake()->optional()->date(),
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/ld+json',
            ]
        );

        $response->assertStatus(201);
        $response->assertHeader('content-type', 'application/ld+json');
        $response->assertJsonFragment([
            '@context' => '/api/contexts/Book',
            '@type' => 'Book',
            'name' => 'Don Quichotte',
        ]);
        $this->assertMatchesRegularExpression('~^/api/books/~', $response->json('@id'));
    }

    public function testCreateBookWithAnIriWithoutRoute(): void
    {
        $response = $this->postJson(
            '/api/books',
            [
                'name' => 'Don Quichotte',
                'author' => '/api/nope/1',
                'isbn' => fake()->isbn13(),
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/ld+json',
            ]
        );

        $response->assertStatus(400);
        $this->assertStringContainsString('Invalid IRI "/api/nope/1"', $response->json('detail'));
    }

    public function testCreateBookWithAnInvalidType(): void
    {
        AuthorFactory::new()->create();
        $response = $this->postJson(
            '/api/books',
            [
                'name' => 123,
                'author' => $this->getIriFromResource(Author::find(1)),
                'isbn' => fake()->isbn13(),
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/ld+json',
            ]
        );

        $response->assertStatus(400);
    }

    /**
     * @param Application $app
     */
    protected function usePreviouslyPublishedExceptionToStatus($app): void
    {
        $app['config']->set('api-platform.exception_to_status', [
            AuthenticationException::class => 401,
            AuthorizationException::class => 403,
        ]);
    }

    #[DefineEnvironment('usePreviouslyPublishedExceptionToStatus')]
    public function testCreateBookWithAnInvalidTypeAndAPreviouslyPublishedConfig(): void
    {
        AuthorFactory::new()->create();
        $response = $this->postJson(
            '/api/books',
            [
                'name' => 123,
                'author' => $this->getIriFromResource(Author::find(1)),
                'isbn' => fake()->isbn13(),
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/ld+json',
            ]
        );

        $response->assertStatus(400);
    }

    public function testUpdateBook(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $book = Book::first();
        $iri = $this->getIriFromResource($book);
        $response = $this->putJson(
            $iri,
            [
                'name' => 'updated title',
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/ld+json',
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment([
            'name' => 'updated title',
        ]);
    }

    public function testPatchBook(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $book = Book::first();
        $iri = $this->getIriFromResource($book);
        $response = $this->patchJson(
            $iri,
            [
                'name' => 'updated title',
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/merge-patch+json',
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment([
            '@id' => $iri,
            'name' => 'updated title',
        ]);
    }

    public function testDeleteBook(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $book = Book::first();
        $iri = $this->getIriFromResource($book);
        $response = $this->delete($iri, headers: ['accept' => 'application/ld+json']);
        $response->assertStatus(204);
        $this->assertNull(Book::find($book->id));
    }

    public function testPatchBookAuthor(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $book = Book::first();
        $iri = $this->getIriFromResource($book);
        $author = Author::find(2);
        $authorIri = $this->getIriFromResource($author);
        $response = $this->patchJson(
            $iri,
            [
                'author' => $authorIri,
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/merge-patch+json',
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment([
            '@id' => $iri,
            'author' => $authorIri,
        ]);
    }

    public function testSkolemIris(): void
    {
        $response = $this->get('/api/outputs', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $response->assertJsonFragment([
            '@type' => 'NotAResource',
            'name' => 'test',
        ]);

        $this->assertMatchesRegularExpression('~^/api/.well-known/genid/~', $response->json('@id'));
    }

    public function testOutputHasItsOwnContext(): void
    {
        $response = $this->get('/api/outputs', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $this->assertSame('/api/contexts/NotAResource', $response->json('@context'));

        $this->get('/api/contexts/NotAResource', ['accept' => 'application/ld+json'])->assertStatus(200);
    }

    public function testViewHasTheIdAndTypeOfItsResource(): void
    {
        $response = $this->get('/api/view_books/1/summary', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $this->assertSame('/api/view_books/1', $response->json('@id'));
        $this->assertSame('ViewBook', $response->json('@type'));
    }

    public function testSubresourceCollection(): void
    {
        PostFactory::new()->has(CommentFactory::new()->count(10))->count(10)->create();
        $response = $this->get('/api/posts', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');

        $response->assertJsonFragment([
            '@context' => '/api/contexts/Post',
            '@id' => '/api/posts',
            '@type' => 'Collection',
            'totalItems' => 10,
        ]);
        $response->assertJsonCount(10, 'member');
        $postIri = $response->json('member.0.@id');
        $commentsIri = $response->json('member.0.comments');
        $this->assertMatchesRegularExpression('~^/api/posts/\d+/comments$~', $commentsIri);
        $response = $this->get($commentsIri, ['accept' => 'application/ld+json']);
        $response->assertJsonFragment([
            '@context' => '/api/contexts/Comment',
            '@id' => $commentsIri,
            '@type' => 'Collection',
            'totalItems' => 10,
        ]);

        $commentIri = $response->json('member.0.@id');
        $response = $this->get($commentIri, ['accept' => 'application/ld+json']);
        $response->assertJsonFragment([
            '@id' => $commentIri,
            'post' => $postIri,
        ]);
    }

    public function testCreateNotValid(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $author = Author::find(1);
        $response = $this->postJson(
            '/api/books',
            [
                'name' => 'Don Quichotte',
                'author' => $this->getIriFromResource($author),
                'isbn' => 'test@foo',
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/ld+json',
            ]
        );

        $response->assertStatus(422);
        $response->assertHeader('content-type', 'application/problem+json');
        $response->assertJsonFragment([
            '@context' => '/api/contexts/ValidationError',
            '@type' => 'ValidationError',
            'description' => 'The isbn field must only contain letters and numbers.',
        ]);

        $violations = $response->json('violations');
        $this->assertCount(1, $violations);
        $this->assertEquals($violations[0], ['propertyPath' => 'isbn', 'message' => 'The isbn field must only contain letters and numbers.']);
    }

    public function testCreateNotValidPost(): void
    {
        $response = $this->postJson(
            '/api/posts',
            [
            ],
            [
                'accept' => 'application/ld+json',
                'content_type' => 'application/ld+json',
            ]
        );

        $response->assertStatus(422);
        $response->assertHeader('content-type', 'application/problem+json');
        $response->assertJsonFragment([
            '@context' => '/api/contexts/ValidationError',
            '@type' => 'ValidationError',
            'description' => 'The title field is required.',
        ]);

        $violations = $response->json('violations');
        $this->assertCount(1, $violations);
        $this->assertEquals($violations[0], ['propertyPath' => 'title', 'message' => 'The title field is required.']);
    }

    public function testSluggable(): void
    {
        SluggableFactory::new()->count(10)->create();
        $response = $this->get('/api/sluggables', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $response->assertJsonFragment([
            '@context' => '/api/contexts/Sluggable',
            '@id' => '/api/sluggables',
            '@type' => 'Collection',
            'totalItems' => 10,
        ]);
        $iri = $response->json('member.0.@id');
        $response = $this->get($iri, ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
    }

    public function testApiDocsRegex(): void
    {
        $response = $this->get('/api/notexists', ['accept' => 'application/ld+json']);
        $response->assertNotFound();
    }

    public function testJsonLdContextHasCorrectContentType(): void
    {
        $response = $this->get('/api/contexts/Entrypoint', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $this->assertArrayHasKey('@context', $response->json());
    }

    public function testJsonLdResourceContextHasCorrectContentType(): void
    {
        $response = $this->get('/api/contexts/Book', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $this->assertArrayHasKey('@context', $response->json());
    }

    public function testJsonLdContextDefaultsToEntrypoint(): void
    {
        $response = $this->get('/api/contexts/', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $this->assertArrayHasKey('@context', $response->json());
    }

    public function testHidden(): void
    {
        PostFactory::new()->has(CommentFactory::new()->count(10))->count(10)->create();
        $response = $this->get('/api/posts/1/comments/1', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $response->assertJsonMissingPath('internalNote');
    }

    public function testVisible(): void
    {
        BookFactory::new()->has(AuthorFactory::new())->count(10)->create();
        $response = $this->get('/api/books', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $this->assertStringNotContainsString('internalNote', (string) $response->getContent());
    }

    public function testError(): void
    {
        $response = $this->post('/api/books', ['content-type' => 'application/vnd.api+json']);
        $response->assertStatus(415);
        $content = $response->json();
        $this->assertArrayHasKey('trace', $content);
    }

    public function testErrorNotFound(): void
    {
        $response = $this->get('/api/books/asd', ['accept' => 'application/ld+json']);
        $response->assertStatus(404);
        $content = $response->json();
        $this->assertArrayHasKey('status', $content);
        $this->assertEquals(404, $content['status']);
    }

    public function testRelationWithGroups(): void
    {
        WithAccessorFactory::new()->create();
        $response = $this->get('/api/with_accessors/1', ['accept' => 'application/ld+json']);
        $content = $response->json();
        $this->assertArrayHasKey('relation', $content);
        $this->assertArrayHasKey('name', $content['relation']);
    }

    /**
     * @see https://github.com/api-platform/core/issues/6779
     */
    public function testSimilarRoutesWithFormat(): void
    {
        $response = $this->get('/api/staff_position_histories?page=1', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $this->assertSame('/api/staff_position_histories', $response->json()['@id']);
    }

    public function testResourceWithOptionModel(): void
    {
        $response = $this->get('/api/resource_with_models?page=1', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/ld+json');
        $response->assertJsonFragment([
            '@context' => '/api/contexts/ResourceWithModel',
            '@id' => '/api/resource_with_models',
            '@type' => 'Collection',
        ]);
    }

    public function testCustomRelation(): void
    {
        $response = $this->get('/api/home', headers: ['accept' => ['application/ld+json']]);
        $home = $response->json();
        $this->assertArrayHasKey('order', $home);
        $this->assertArrayHasKey('id', $home['order']);
        $this->assertArrayHasKey('number', $home['order']);
    }

    public function testPostIssue7338Input(): void
    {
        $data = [
            'title' => 'Test Title',
            'description' => 'Test Description', // description should not be denormalized because of serialization groups
        ];

        $response = $this->postJson('/api/issue7338_reproducers/input', $data, ['accept' => 'application/ld+json', 'content-type' => 'application/ld+json']);
        $response->assertStatus(201);
        $response->assertJson(['title' => 'Test Title']);
    }

    public function testGetIssue7338Output(): void
    {
        $response = $this->getJson('/api/issue7338_reproducers/1/output', ['accept' => 'application/ld+json']);
        $response->assertStatus(200);
        $response->assertJson(['name' => 'Test Name']);
    }
}
