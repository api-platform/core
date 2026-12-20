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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\McpTool;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'McpDeserializeTool',
    operations: [],
    mcp: [
        'deserialize_tool' => new McpTool(
            denormalizationContext: ['groups' => ['mcp_write']],
            deserialize: true,
            processor: [self::class, 'process'],
        ),
    ]
)]
class McpDeserializeTool
{
    #[Groups(['mcp_write'])]
    public ?string $title = null;

    public ?string $status = null;

    #[Groups(['mcp_write'])]
    public ?\DateTimeImmutable $publishedAt = null;

    public static function process(mixed $data): mixed
    {
        return $data;
    }
}
