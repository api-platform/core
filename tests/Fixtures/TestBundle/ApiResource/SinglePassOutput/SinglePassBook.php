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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SinglePassOutput;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;

#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/single_pass_books/{id}',
            output: SinglePassBookOutput::class,
            provider: [self::class, 'provide'],
        ),
        new Get(
            uriTemplate: '/single_pass_media/{id}',
            output: SinglePassMedia::class,
            provider: [self::class, 'provideMedia'],
        ),
        new GetCollection(
            uriTemplate: '/single_pass_books',
            output: SinglePassBookOutput::class,
            provider: [self::class, 'provideCollection'],
        ),
        new Post(
            uriTemplate: '/single_pass_book_authors',
            output: SinglePassAuthor::class,
            itemUriTemplate: '/single_pass_books/{id}',
            deserialize: false,
            processor: [self::class, 'processAuthor'],
        ),
        new Post(
            uriTemplate: '/single_pass_book_summaries',
            output: SinglePassBookSummary::class,
            itemUriTemplate: '/single_pass_books/{id}',
            deserialize: false,
            processor: [self::class, 'processSummary'],
        ),
        new Post(
            uriTemplate: '/single_pass_book_outputs',
            output: SinglePassBookOutput::class,
            itemUriTemplate: '/single_pass_books/{id}',
            deserialize: false,
            processor: [self::class, 'processOutput'],
        ),
    ],
    graphQlOperations: [
        new Query(
            output: SinglePassBookOutput::class,
            provider: [self::class, 'provide'],
        ),
        new Query(
            name: 'details',
            shortName: 'SinglePassBookDetails',
            output: SinglePassBookDetails::class,
            provider: [self::class, 'provideDetails'],
        ),
    ],
)]
class SinglePassBook
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    public string $title = '';

    public string $isbn = '';

    public static function provide(Operation $operation, array $uriVariables = []): SinglePassBookOutput
    {
        return new SinglePassBookOutput((int) ($uriVariables['id'] ?? 1), 'Dune');
    }

    public static function provideDetails(Operation $operation, array $uriVariables = []): SinglePassBookDetails
    {
        return new SinglePassBookDetails((int) ($uriVariables['id'] ?? 1), 'Dune', new SinglePassAuthor(7, 'Frank Herbert'));
    }

    /**
     * @return list<SinglePassBookOutput>
     */
    public static function provideCollection(): array
    {
        return [new SinglePassBookOutput(1, 'Dune'), new SinglePassBookOutput(2, 'Hyperion')];
    }

    public static function processAuthor(mixed $data, Operation $operation): SinglePassAuthor
    {
        return new SinglePassAuthor(1, 'Frank Herbert');
    }

    public static function processSummary(mixed $data, Operation $operation): SinglePassBookSummary
    {
        return new SinglePassBookSummaryImpl(1, 'Dune');
    }

    public static function processOutput(mixed $data, Operation $operation): SinglePassBookOutput
    {
        return new SinglePassBookOutput(1, 'Dune');
    }

    public static function provideMedia(): SinglePassMedia
    {
        return new SinglePassEbook();
    }
}
