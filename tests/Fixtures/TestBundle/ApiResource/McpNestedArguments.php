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

use ApiPlatform\Metadata\McpTool;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;

#[McpTool(
    name: 'describe_nested_arguments',
    description: 'Describe how nested arguments reach the input object',
    processor: [McpNestedArguments::class, 'process']
)]
final class McpNestedArguments
{
    /**
     * @param array<string, mixed> $filters
     * @param list<string>         $tags
     * @param array<string, mixed> $options
     */
    public function __construct(
        public string $label = '',
        public array $filters = [],
        public array $tags = [],
        public array $options = [],
    ) {
    }

    public static function process(self $data): CallToolResult
    {
        return new CallToolResult([new TextContent(json_encode([
            'label' => $data->label,
            'filters' => $data->filters,
            'filtersType' => get_debug_type($data->filters),
            'tags' => $data->tags,
            'options' => $data->options,
            'optionsType' => get_debug_type($data->options),
        ], \JSON_THROW_ON_ERROR))]);
    }
}
