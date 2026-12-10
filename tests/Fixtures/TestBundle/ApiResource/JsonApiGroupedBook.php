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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    operations: [new Get(provider: [self::class, 'provide'])],
    normalizationContext: ['groups' => ['grouped_book:read'], 'disable_json_schema_serializer_groups' => false],
)]
class JsonApiGroupedBook
{
    #[ApiProperty(identifier: true)]
    #[Groups(['grouped_book:read'])]
    public ?string $id = null;

    #[Groups(['grouped_book:read'])]
    public string $title = '';

    #[Groups(['grouped_book:read'])]
    public ?JsonApiGroupedAuthor $author = null;

    public static function provide(): self
    {
        return new self();
    }
}
