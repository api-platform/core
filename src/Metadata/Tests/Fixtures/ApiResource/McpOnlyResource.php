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

namespace ApiPlatform\Metadata\Tests\Fixtures\ApiResource;

use ApiPlatform\Metadata\McpResource;
use ApiPlatform\Metadata\McpTool;

#[McpTool(name: 'mcp_only_tool')]
#[McpResource(uri: 'resource://mcp-only', name: 'mcp_only_resource')]
final class McpOnlyResource
{
}
