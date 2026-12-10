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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\CollectedOutput;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;

#[Get(uriTemplate: '/collected_output_books/{id}', provider: [self::class, 'provide'])]
class CollectedOutputBook
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    public string $title = '';

    public static function create(int $id, string $title): self
    {
        $book = new self();
        $book->id = $id;
        $book->title = $title;

        return $book;
    }

    public static function provide(): self
    {
        return self::create(1, 'Dune');
    }
}
