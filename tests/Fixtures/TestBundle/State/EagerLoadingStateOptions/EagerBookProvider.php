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

namespace ApiPlatform\Tests\Fixtures\TestBundle\State\EagerLoadingStateOptions;

use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerAuthorOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerAuthorSummary;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerAwardOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerCountryOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerCyclicAuthorOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerCyclicCountryOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBookWithCyclicAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBookWithNestedAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerReviewOutput;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerBook;

final class EagerBookProvider implements ProviderInterface
{
    public function __construct(private readonly CollectionProvider $collectionProvider)
    {
    }

    /**
     * @return list<EagerProviderBook|EagerProviderBookWithNestedAuthor|EagerProviderBookWithCyclicAuthor>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $books = [];
        /** @var EagerBook $book */
        foreach ($this->collectionProvider->provide($operation, $uriVariables, $context) as $book) {
            $books[] = match ($operation->getClass()) {
                EagerProviderBook::class => new EagerProviderBook(
                    $book->id,
                    $book->title,
                    new EagerAuthorSummary($book->author->name),
                    array_map(static fn ($review): EagerReviewOutput => new EagerReviewOutput($review->rating), $book->reviews->getValues()),
                ),
                EagerProviderBookWithCyclicAuthor::class => new EagerProviderBookWithCyclicAuthor(
                    $book->id,
                    $book->title,
                    new EagerCyclicAuthorOutput(
                        $book->author->name,
                        new EagerCyclicCountryOutput($book->author->country->name),
                    ),
                ),
                default => new EagerProviderBookWithNestedAuthor(
                    $book->id,
                    $book->title,
                    new EagerAuthorOutput(
                        $book->author->name,
                        new EagerCountryOutput($book->author->country->name),
                        array_map(static fn ($award): EagerAwardOutput => new EagerAwardOutput($award->name), $book->author->awards->getValues()),
                    ),
                ),
            };
        }

        return $books;
    }
}
