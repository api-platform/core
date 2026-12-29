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

namespace ApiPlatform\Mcp\Tests\JsonSchema;

use ApiPlatform\JsonSchema\Schema;
use ApiPlatform\JsonSchema\SchemaFactoryInterface;
use ApiPlatform\Mcp\JsonSchema\ToolInputSchemaFactory;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\McpToolCollection;
use PHPUnit\Framework\TestCase;

class ToolInputSchemaFactoryTest extends TestCase
{
    public function testCollectionToolWithoutInputHasAnObjectSchema(): void
    {
        // What the schema factory returns for a collection operation on the resource class itself
        $collectionSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        $collectionSchema['type'] = 'array';
        $collectionSchema['items'] = ['type' => 'object', 'description' => 'List books'];

        $inner = $this->createStub(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($collectionSchema);

        $schema = (new ToolInputSchemaFactory($inner))->create(new McpToolCollection(name: 'list_books', class: \stdClass::class));

        $this->assertSame('object', $schema['type']);
        $this->assertArrayNotHasKey('items', $schema);
        $this->assertArrayNotHasKey('$schema', $schema);
    }

    public function testObjectSchemaIsKept(): void
    {
        $objectSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($objectSchema['$schema']);
        $objectSchema['type'] = 'object';
        $objectSchema['properties'] = ['page' => ['type' => 'integer']];

        $inner = $this->createStub(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($objectSchema);

        $schema = (new ToolInputSchemaFactory($inner))->create(new McpTool(name: 'search_books', class: \stdClass::class));

        $this->assertSame(['type' => 'object', 'properties' => ['page' => ['type' => 'integer']]], $schema);
    }
}
