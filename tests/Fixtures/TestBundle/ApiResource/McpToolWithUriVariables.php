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
use ApiPlatform\Metadata\Operation;

#[ApiResource(
    shortName: 'McpToolWithUriVariables',
    operations: [],
    mcp: [
        'get_item_by_id' => new McpTool(
            description: 'Get an item by id',
            uriVariables: ['id'],
            provider: [self::class, 'provide'],
        ),
    ]
)]
final class McpToolWithUriVariables
{
    public string $id = '';

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): self
    {
        $item = new self();
        $item->id = $uriVariables['id'];

        return $item;
    }
}
