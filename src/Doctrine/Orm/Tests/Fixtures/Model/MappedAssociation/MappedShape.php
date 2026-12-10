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

namespace ApiPlatform\Doctrine\Orm\Tests\Fixtures\Model\MappedAssociation;

use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Transform\MapCollection;

class MappedShape
{
    public ?object $author = null;
    public ?object $hidden = null;
    public ?object $computed = null;
    public ?object $renamed = null;
    public ?object $conditionallyRenamed = null;
    public ?object $transformedRename = null;
    public array $reviews = [];

    #[Map(source: 'author')]
    public ?object $writer = null;

    #[Map(source: 'author', if: 'is_object')]
    public ?object $maybeAuthor = null;

    #[Map(source: 'author', transform: 'strval')]
    public ?object $authorName = null;

    #[Map(transform: [self::class, 'fromAuthor'])]
    public ?object $authorSummary = null;

    #[Map(source: 'reviews', transform: new MapCollection())]
    public array $comments = [];

    #[Map(source: 'reviews', transform: MapCollection::class)]
    public array $notes = [];

    #[Map(source: 'reviews', transform: [new MapCollection()])]
    public array $ratings = [];

    #[Map(source: 'reviews', transform: [new MapCollection(), 'iterator_to_array'])]
    public array $mixedTransforms = [];

    public static function fromAuthor(object $author): object
    {
        return $author;
    }
}
