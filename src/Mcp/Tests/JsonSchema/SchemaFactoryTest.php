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
use ApiPlatform\Mcp\JsonSchema\SchemaFactory;
use ApiPlatform\Metadata\McpResource;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\McpToolCollection;
use PHPUnit\Framework\TestCase;

class SchemaFactoryTest extends TestCase
{
    public function testFlatSchemaPassesThrough(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Dummy'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Dummy';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $this->assertSame('object', $arr['type']);
        $this->assertSame(['name' => ['type' => 'string']], $arr['properties']);
        $this->assertArrayNotHasKey('$ref', $arr);
        $this->assertArrayNotHasKey('definitions', $arr);
        $this->assertArrayNotHasKey('$schema', $arr);
    }

    public function testRefIsResolved(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Wrapper'] = new \ArrayObject([
            '$ref' => '#/definitions/Actual',
        ]);
        $definitions['Actual'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Wrapper';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $this->assertSame('object', $arr['type']);
        $this->assertSame(['id' => ['type' => 'integer']], $arr['properties']);
        $this->assertArrayNotHasKey('$ref', $arr);
        $this->assertArrayNotHasKey('definitions', $arr);
    }

    public function testAllOfIsMerged(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'description' => 'A dummy resource',
            'allOf' => [
                ['$ref' => '#/definitions/Part1'],
                ['$ref' => '#/definitions/Part2'],
            ],
        ]);
        $definitions['Part1'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
            ],
            'required' => ['name'],
        ]);
        $definitions['Part2'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'email' => ['type' => 'string'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'jsonld');

        $arr = $result->getArrayCopy();
        $this->assertSame('object', $arr['type']);
        $this->assertSame('A dummy resource', $arr['description']);
        $this->assertArrayHasKey('name', $arr['properties']);
        $this->assertArrayHasKey('email', $arr['properties']);
        $this->assertSame(['name'], $arr['required']);
        $this->assertArrayNotHasKey('allOf', $arr);
        $this->assertArrayNotHasKey('$ref', $arr);
        $this->assertArrayNotHasKey('definitions', $arr);
    }

    public function testMissingTypeGetsObjectAdded(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['NoType'] = new \ArrayObject([
            'properties' => [
                'foo' => ['type' => 'string'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/NoType';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $this->assertSame('object', $arr['type']);
        $this->assertSame(['foo' => ['type' => 'string']], $arr['properties']);
    }

    public function testEmptySchemasStayEmptyObjects(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['WithMixed'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'anything' => new \ArrayObject(),
                'described' => new \ArrayObject(['description' => 'x']),
                'values' => new \ArrayObject([
                    'type' => 'array',
                    'items' => new \ArrayObject(),
                ]),
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/WithMixed';

        $inner = $this->createStub(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $properties = $result->getArrayCopy()['properties'];
        $this->assertSame('{}', json_encode($properties['anything']));
        $this->assertSame('{}', json_encode($properties['values']['items']));
        $this->assertArrayNotHasKey('type', $properties['described']);
    }

    public function testNestedRefInsideAllOf(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'allOf' => [
                ['$ref' => '#/definitions/Middle'],
            ],
        ]);
        $definitions['Middle'] = new \ArrayObject([
            '$ref' => '#/definitions/Leaf',
        ]);
        $definitions['Leaf'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'deep' => ['type' => 'boolean'],
            ],
            'required' => ['deep'],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $this->assertSame('object', $arr['type']);
        $this->assertSame(['deep' => ['type' => 'boolean']], $arr['properties']);
        $this->assertSame(['deep'], $arr['required']);
    }

    public function testCircularRefFallsBackToObject(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['A'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'b' => ['$ref' => '#/definitions/B'],
            ],
        ]);
        $definitions['B'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'a' => ['$ref' => '#/definitions/A'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/A';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $this->assertSame('object', $arr['type']);
        // A.b resolves B, B.a resolves A again, then A.b hits the cycle and breaks
        $this->assertSame(['type' => 'object'], $arr['properties']['b']['properties']['a']['properties']['b']);
    }

    public function testAllOfInsidePropertyIsResolved(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'nested' => [
                    'allOf' => [
                        ['$ref' => '#/definitions/PartA'],
                        ['$ref' => '#/definitions/PartB'],
                    ],
                ],
            ],
        ]);
        $definitions['PartA'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'x' => ['type' => 'integer'],
            ],
        ]);
        $definitions['PartB'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'y' => ['type' => 'string'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $this->assertSame('object', $arr['type']);
        $this->assertArrayHasKey('x', $arr['properties']['nested']['properties']);
        $this->assertArrayHasKey('y', $arr['properties']['nested']['properties']);
        $this->assertArrayNotHasKey('allOf', $arr['properties']['nested']);
    }

    public function testSameRefUsedTwiceIsResolvedBothTimes(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'address' => ['$ref' => '#/definitions/Address'],
                'billingAddress' => ['$ref' => '#/definitions/Address'],
            ],
        ]);
        $definitions['Address'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'street' => ['type' => 'string'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        // Both properties should be fully resolved (not circular-ref fallback)
        $this->assertSame(['street' => ['type' => 'string']], $arr['properties']['address']['properties']);
        $this->assertSame(['street' => ['type' => 'string']], $arr['properties']['billingAddress']['properties']);
    }

    public function testUnresolvableRefFallsBackToObject(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            '$ref' => '#/definitions/DoesNotExist',
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $this->assertSame(['type' => 'object'], $arr);
    }

    public function testOneOfPropertyKeepsSubSchemasWithoutTypeFallback(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                '@context' => new \ArrayObject([
                    'oneOf' => [
                        ['type' => 'string'],
                        [
                            'type' => 'object',
                            'properties' => [
                                '@vocab' => ['type' => 'string'],
                            ],
                            'required' => ['@vocab'],
                        ],
                    ],
                ]),
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $context = $arr['properties']['@context'];
        $this->assertArrayNotHasKey('type', $context);
        $this->assertArrayHasKey('oneOf', $context);
        $this->assertSame(['type' => 'string'], $context['oneOf'][0]);
        $this->assertSame('object', $context['oneOf'][1]['type']);
        $this->assertSame(['@vocab' => ['type' => 'string']], $context['oneOf'][1]['properties']);
    }

    public function testAnyOfPropertyKeepsSubSchemasWithoutTypeFallback(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'value' => new \ArrayObject([
                    'anyOf' => [
                        ['type' => 'string'],
                        ['type' => 'integer'],
                    ],
                ]),
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $value = $arr['properties']['value'];
        $this->assertArrayNotHasKey('type', $value);
        $this->assertSame([['type' => 'string'], ['type' => 'integer']], $value['anyOf']);
    }

    /**
     * @see https://github.com/api-platform/core/issues/8266
     *
     * A nullable embedded relation is emitted upstream as
     * anyOf: [ {$ref: #/definitions/...}, {type: null} ]. The flattener drops the
     * definitions block, so the $ref nested inside the anyOf must be resolved during
     * recursion — otherwise it survives as a dangling reference.
     */
    public function testRefInsideAnyOfIsResolved(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'related' => new \ArrayObject([
                    'anyOf' => [
                        ['$ref' => '#/definitions/Related.jsonld'],
                        ['type' => 'null'],
                    ],
                ]),
            ],
        ]);
        $definitions['Related.jsonld'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'jsonld');

        $arr = $result->getArrayCopy();
        $related = $arr['properties']['related'];

        // The $ref member must be resolved to its target object, leaving no dangling reference.
        $this->assertArrayNotHasKey('$ref', $related['anyOf'][0]);
        $this->assertSame('object', $related['anyOf'][0]['type']);
        $this->assertSame(['name' => ['type' => 'string']], $related['anyOf'][0]['properties']);

        // The nullable member is left untouched and the anyOf keeps no spurious type fallback.
        $this->assertSame(['type' => 'null'], $related['anyOf'][1]);
        $this->assertArrayNotHasKey('type', $related);
    }

    /**
     * A single-item MCP operation has no routed item URI (Mcp\Routing\IriConverter returns null),
     * so the output schema must advertise `gen_id` as false to drop the required `@id`.
     */
    public function testSingleItemMcpOperationForcesGenIdFalse(): void
    {
        foreach ([new McpTool(class: \stdClass::class), new McpResource(uri: 'app://dummy', class: \stdClass::class)] as $operation) {
            $captured = null;
            $inner = $this->createMock(SchemaFactoryInterface::class);
            $inner->method('buildSchema')->willReturnCallback(function (...$args) use (&$captured): Schema {
                $captured = $args[5] ?? null;

                return $this->emptyObjectSchema();
            });

            $factory = new SchemaFactory($inner);
            $factory->buildSchema('App\\Dummy', 'jsonld', Schema::TYPE_OUTPUT, $operation);

            $this->assertFalse($captured['gen_id'] ?? null, $operation::class.' must force gen_id to false');
        }
    }

    public function testMcpToolCollectionDoesNotForceGenIdFalse(): void
    {
        $captured = 'untouched';
        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturnCallback(function (...$args) use (&$captured): Schema {
            $captured = $args[5] ?? null;

            return $this->emptyObjectSchema();
        });

        $factory = new SchemaFactory($inner);
        $factory->buildSchema('App\\Dummy', 'jsonld', Schema::TYPE_OUTPUT, new McpToolCollection(class: \stdClass::class));

        $this->assertNull($captured);
    }

    public function testInputSchemaDoesNotForceGenIdFalse(): void
    {
        $captured = 'untouched';
        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturnCallback(function (...$args) use (&$captured): Schema {
            $captured = $args[5] ?? null;

            return $this->emptyObjectSchema();
        });

        $factory = new SchemaFactory($inner);
        $factory->buildSchema('App\\Dummy', 'json', Schema::TYPE_INPUT, new McpTool(class: \stdClass::class));

        $this->assertNull($captured);
    }

    /**
     * @see https://github.com/api-platform/core/issues/8504
     *
     * A nullable property is emitted upstream as `type: ["string", "null"]`. Several MCP clients
     * read `type` as a single string, so the flattener must rewrite the array form into `anyOf`
     * branches, each with a single `type`, while keeping sibling keywords in place.
     */
    public function testArrayTypeIsSplitIntoAnyOf(): void
    {
        $innerSchema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($innerSchema['$schema']);
        $definitions = $innerSchema->getDefinitions();
        $definitions['Root'] = new \ArrayObject([
            'type' => 'object',
            'properties' => [
                'name' => new \ArrayObject([
                    'type' => ['string', 'null'],
                    'description' => 'A nullable name',
                ]),
            ],
        ]);
        $innerSchema['$ref'] = '#/definitions/Root';

        $inner = $this->createMock(SchemaFactoryInterface::class);
        $inner->method('buildSchema')->willReturn($innerSchema);

        $factory = new SchemaFactory($inner);
        $result = $factory->buildSchema('App\\Dummy', 'json');

        $arr = $result->getArrayCopy();
        $name = $arr['properties']['name'];

        $this->assertArrayNotHasKey('type', $name, 'the array `type` must be removed');
        $this->assertSame([['type' => 'string'], ['type' => 'null']], $name['anyOf']);
        $this->assertSame('A nullable name', $name['description'], 'sibling keywords are preserved');
    }

    private function emptyObjectSchema(): Schema
    {
        $schema = new Schema(Schema::VERSION_JSON_SCHEMA);
        unset($schema['$schema']);
        $schema->getDefinitions()['Dummy'] = new \ArrayObject(['type' => 'object']);
        $schema['$ref'] = '#/definitions/Dummy';

        return $schema;
    }
}
