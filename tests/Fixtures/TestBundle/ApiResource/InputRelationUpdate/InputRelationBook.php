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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\InputRelationUpdate;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;

#[Get(uriTemplate: '/input_relation_books/{id}', provider: [self::class, 'provide'])]
#[Post(uriTemplate: '/input_relation_books', input: InputRelationBookInput::class, processor: [self::class, 'process'])]
class InputRelationBook
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    public ?string $authorName = null;

    public bool $authorProvided = false;

    public static function provide(): self
    {
        $book = new self();
        $book->id = 1;

        return $book;
    }

    public static function process(InputRelationBookInput $data): self
    {
        $book = self::provide();
        $book->authorName = $data->author?->name;
        $book->authorProvided = $data->author->provided ?? false;

        return $book;
    }
}
