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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerBookTitle;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerMappedBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerOutputDrivenEdition;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\EagerLoadingStateOptions\EagerProviderBookWithNestedAuthor;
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
            EagerMappedBook::class,
            EagerTransformedBook::class,
            EagerBookTitle::class,
            EagerOutputDrivenEdition::class,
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

    public function testObjectMapperJoinsTheRenamedAssociations(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_mapped_books');

        $this->assertSame([
            'id' => 1,
            'title' => 'Book 1',
            'writer' => ['name' => 'Author 1', 'country' => ['name' => 'Country 1'], 'awards' => [['name' => 'Award 1-1'], ['name' => 'Award 1-2']]],
            'comments' => [['rating' => 1], ['rating' => 2]],
        ], $member[0]);
        $this->assertQueryCount(3, $queries);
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
        $this->assertStringNotContainsString(' JOIN ', implode("\n", $queries));
    }

    public function testOutputClassDrivesTheJoins(): void
    {
        [$member, $queries] = $this->requestCollection('/eager_output_driven_editions');

        $this->assertSame(['id' => 1, 'label' => 'Edition 1', 'publisher' => ['name' => 'Publisher 1']], $member[0]);
        $this->assertQueryCount(2, $queries);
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

        /** @var DoctrineDataCollector $collector */
        $collector = $client->getProfile()->getCollector('db');
        $queries = array_values(array_filter(
            array_column($collector->getQueries()['default'] ?? [], 'sql'),
            static fn (string $sql): bool => str_starts_with($sql, 'SELECT') && str_contains($sql, 'Eager'),
        ));

        return [$member, $queries];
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
