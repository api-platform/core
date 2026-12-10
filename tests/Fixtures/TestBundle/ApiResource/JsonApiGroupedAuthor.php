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
    normalizationContext: ['groups' => ['grouped_author:read'], 'disable_json_schema_serializer_groups' => false],
)]
class JsonApiGroupedAuthor
{
    #[ApiProperty(identifier: true)]
    #[Groups(['grouped_book:read', 'grouped_author:read'])]
    public ?string $id = null;

    #[Groups(['grouped_book:read', 'grouped_author:read'])]
    public string $name = '';

    public string $secret = '';

    public static function provide(): self
    {
        return new self();
    }
}
