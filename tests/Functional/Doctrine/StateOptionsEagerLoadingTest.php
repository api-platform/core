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

namespace ApiPlatform\Tests\Functional\Doctrine;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerBookTitle;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerBookWithReviewIris;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerEditionReport;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerMappedBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerMaxDepthBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerOutputDrivenEdition;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerPartialEdition;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBookWithCyclicAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBookWithNestedAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerReviewResource;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerTransformedBook;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerAward;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerBook;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerCountry;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerEdition;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerPublisher;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\EagerLoadingStateOptions\EagerReview;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use PHPUnit\Framework\Attributes\RequiresPhp;
use Symfony\Component\ObjectMapper\Transform\MapCollection;

final class StateOptionsEagerLoadingTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [
            EagerProviderBook::class,
            EagerProviderBookWithNestedAuthor::class,
            EagerProviderBookWithCyclicAuthor::class,
            EagerMappedBook::class,
            EagerMaxDepthBook::class,
            EagerTransformedBook::class,
            EagerBookTitle::class,
            EagerOutputDrivenEdition::class,
            EagerEditionReport::class,
            EagerPartialEdition::class,
            EagerReviewResource::class,
            EagerBookWithReviewIris::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->isMongoDB()) {
            $this->markTestSkipped('Eager loading is ORM only.');
        }

        $this->recreateSchema([EagerCountry::class, EagerAuthor::class, EagerAward::class, EagerBook::class, EagerReview::class, EagerPublisher::class, EagerEdition::class]);
        $this->loadFixtures();
    }

    public function testCustomProviderJoinsTheEmbeddedRelations(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_provider_books');

        $this->assertSame(['id' => 1, 'title' => 'Book 1', 'author' => ['name' => 'Author 1'], 'reviews' => [['rating' => 1], ['rating' => 2]]], $member[0]);
        $this->assertQueryCount(2, $queries);
    }

    public function testCustomProviderJoinsTheNestedEmbeddedRelations(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_provider_books_with_nested_author');

        $this->assertSame(['id' => 1, 'title' => 'Book 1', 'author' => ['name' => 'Author 1', 'country' => ['name' => 'Country 1'], 'awards' => [['name' => 'Award 1-1'], ['name' => 'Award 1-2']]]], $member[0]);
        $this->assertQueryCount(2, $queries);
    }

    public function testCyclicShapesJoinEachEntityShapePairOnce(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_provider_books_with_cyclic_author');

        $this->assertSame(['id' => 1, 'title' => 'Book 1', 'author' => ['name' => 'Author 1', 'country' => ['name' => 'Country 1', 'founder' => null]]], $member[0]);
        $this->assertQueryCount(1, $queries);
        $this->assertSame(2, substr_count(end($queries), 'JOIN EagerAuthor '));
    }

    public function testObjectMapperJoinsTheRenamedAssociations(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_mapped_books');

        $this->assertSame([
            'id' => 1,
            'title' => 'Book 1',
            'writer' => ['name' => 'Author 1', 'country' => ['name' => 'Country 1'], 'awards' => [['name' => 'Award 1-1', 'author' => null], ['name' => 'Award 1-2', 'author' => null]]],
            'comments' => [['rating' => 1], ['rating' => 2]],
        ], $member[0]);
        $this->assertQueryCount(3, $queries);
        $this->assertSame(1, substr_count(end($queries), 'JOIN EagerAuthor '));
    }

    // The unjoined country is a Doctrine proxy class before PHP 8.4, symfony/object-mapper does not read the #[Map] of its parent
    #[RequiresPhp('>=8.4.0')]
    public function testMaxDepthOfTheShapeLimitsTheJoins(): void
    {
        [, $queries] = $this->requestCollection('/eager_max_depth_books');

        $this->assertStringContainsString('JOIN EagerAuthor ', $queries[0]);
        $this->assertStringNotContainsString('JOIN EagerCountry ', $queries[0]);
    }

    public function testObjectMapperJoinsTheRelationsOfAnItem(): void
    {
        $client = self::createClient();
        $client->enableProfiler();
        $response = $client->request('GET', '/eager_mapped_books/1', ['headers' => ['Accept' => 'application/json']]);

        $this->assertResponseIsSuccessful();
        $this->assertSame([
            'id' => 1,
            'title' => 'Book 1',
            'writer' => ['name' => 'Author 1', 'country' => ['name' => 'Country 1'], 'awards' => [['name' => 'Award 1-1', 'author' => null], ['name' => 'Award 1-2', 'author' => null]]],
            'comments' => [['rating' => 1], ['rating' => 2]],
        ], $response->toArray());
        $this->assertQueryCount(1, $this->getQueries($client));
    }

    public function testObjectMapperDoesNotJoinTheRelationsReadByATransform(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_transformed_books');

        $this->assertSame([
            'id' => 1,
            'title' => 'Book 1',
            'author' => ['name' => 'Author 1', 'country' => ['name' => 'Country 1'], 'awards' => [['name' => 'Award 1-1'], ['name' => 'Award 1-2']]],
            'reviews' => [['rating' => 1], ['rating' => 2]],
        ], $member[0]);
        $this->assertQueryCount(16, $queries);
    }

    public function testOutputClassDrivesTheJoins(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_output_driven_editions');

        $this->assertSame(['id' => 1, 'label' => 'Edition 1', 'publisher' => ['name' => 'Publisher 1']], $member[0]);
        $this->assertQueryCount(2, $queries);
    }

    public function testOutputBuiltByAProviderKeepsTheEntityWalk(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_edition_reports');

        $this->assertSame(['publisher' => null, 'label' => 'Edition 1'], $member[0]);
        $this->assertStringNotContainsString(' JOIN ', implode("\n", $queries));
    }

    public function testPartialFetchFullySelectsTheRelationsOfTheShape(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_partial_editions');

        $this->assertSame(['id' => 1, 'label' => 'Edition 1', 'publisher' => ['name' => 'Publisher 1']], $member[0]);
        $this->assertStringContainsString('.city AS ', implode("\n", $queries));
    }

    public function testCollectionOfIrisIsJoined(): void
    {
        if (!property_exists(MapCollection::class, 'targetClass')) {
            $this->markTestSkipped('This test requires symfony/object-mapper >= 8.1');
        }

        [$member, $queries] = $this->requestCollection('/eager_books_with_review_iris');

        $this->assertSame(['id' => 1, 'title' => 'Book 1', 'reviews' => ['/eager_review_resources/1', '/eager_review_resources/2']], $member[0]);
        $this->assertQueryCount(3, $queries);
    }

    public function testResourceWithoutEmbedsJoinsNothing(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_book_titles');

        $this->assertSame(['id' => 1, 'title' => 'Book 1'], $member[0]);
        $this->assertQueryCount(2, $queries);
        $this->assertStringNotContainsString(' JOIN ', implode("\n", $queries));
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function requestCollection(string $uri): array
    {
        $client = self::createClient();
        $client->enableProfiler();
        $response = $client->request('GET', $uri, ['headers' => ['Accept' => 'application/json']]);

        $this->assertResponseIsSuccessful();
        $member = $response->toArray();
        $this->assertCount(6, $member);

        return [$member, $this->getQueries($client)];
    }

    /**
     * @return list<string>
     */
    private function getQueries(Client $client): array
    {
        /** @var DoctrineDataCollector $collector */
        $collector = $client->getProfile()->getCollector('db');

        return array_values(array_filter(
            array_column($collector->getQueries()['default'] ?? [], 'sql'),
            static fn (string $sql): bool => str_starts_with($sql, 'SELECT') && str_contains($sql, 'Eager'),
        ));
    }

    /**
     * @param list<string> $queries
     */
    private function assertQueryCount(int $expected, array $queries): void
    {
        $this->assertCount($expected, $queries, \sprintf("%d queries were run instead of %d:\n%s", \count($queries), $expected, implode("\n", $queries)));
    }

    private function loadFixtures(): void
    {
        $manager = $this->getManager();

        $countries = [];
        foreach ([1, 2] as $i) {
            $country = new EagerCountry();
            $country->name = 'Country '.$i;
            $manager->persist($country);
            $countries[] = $country;
        }

        $bookNumber = 0;
        foreach ([1, 2, 3] as $i) {
            $author = new EagerAuthor();
            $author->name = 'Author '.$i;
            $author->country = $countries[($i - 1) % 2];
            $manager->persist($author);

            foreach ([1, 2] as $j) {
                $award = new EagerAward();
                $award->name = \sprintf('Award %d-%d', $i, $j);
                $award->author = $author;
                $manager->persist($award);
            }

            foreach ([1, 2] as $j) {
                $book = new EagerBook();
                $book->title = 'Book '.++$bookNumber;
                $book->author = $author;
                $manager->persist($book);

                foreach ([1, 2] as $rating) {
                    $review = new EagerReview();
                    $review->rating = $rating;
                    $review->book = $book;
                    $manager->persist($review);
                }
            }
        }

        foreach ([1, 2, 3] as $i) {
            $publisher = new EagerPublisher();
            $publisher->name = 'Publisher '.$i;
            $manager->persist($publisher);

            foreach ([1, 2] as $j) {
                $edition = new EagerEdition();
                $edition->label = 'Edition '.(($i - 1) * 2 + $j);
                $edition->publisher = $publisher;
                $manager->persist($edition);
            }
        }

        $manager->flush();
        $manager->clear();
    }
}
