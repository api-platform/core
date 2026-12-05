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

#[Get(uriTemplate: '/input_relation_authors/{id}', provider: [self::class, 'provide'])]
class InputRelationAuthor
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    public string $name = '';

    #[ApiProperty(writable: false)]
    public bool $provided = false;

    public static function provide(): self
    {
        $author = new self();
        $author->id = 1;
        $author->name = 'Original';
        $author->provided = true;

        return $author;
    }
}
