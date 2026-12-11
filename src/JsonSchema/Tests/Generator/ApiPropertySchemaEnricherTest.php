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

namespace ApiPlatform\JsonSchema\Tests\Generator;

use ApiPlatform\JsonSchema\Generator\ApiPropertySchemaEnricher;
use ApiPlatform\JsonSchema\Generator\ConfigurationFactory;
use ApiPlatform\JsonSchema\Generator\PropertyMetadataAccessor;
use ApiPlatform\JsonSchema\Schema;
use ApiPlatform\JsonSchema\Tests\Fixtures\Enum\IntEnumAsIdentifier;
use ApiPlatform\JsonSchema\Tests\Fixtures\Enum\UnitEnumWithoutBackingValue;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\PropertySchemaEnricher\PropertySchema;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\JsonSchema\SchemaGenerator;
use Symfony\Component\TypeInfo\Type;

class ApiPropertySchemaEnricherTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(SchemaGenerator::class)) {
            $this->markTestSkipped('symfony/json-schema is not installed.');
        }
    }

    public function testNormalizesEnumsInTheMetadataDefault(): void
    {
        $property = new ApiProperty(default: [IntEnumAsIdentifier::FOO, IntEnumAsIdentifier::BAR]);

        $enriched = $this->enrich($property, ['type' => 'array', 'items' => ['type' => 'integer']]);

        $this->assertSame([1, 2], $enriched->schema['default']);
    }

    public function testNormalizesUnitEnumsInTheMetadataDefault(): void
    {
        $property = new ApiProperty(default: [UnitEnumWithoutBackingValue::SECOND]);

        $enriched = $this->enrich($property, ['type' => 'array', 'items' => ['type' => 'string']]);

        $this->assertSame(['SECOND'], $enriched->schema['default']);
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function enrich(ApiProperty $property, array $schema): PropertySchema
    {
        $propertyMetadataFactory = $this->createStub(PropertyMetadataFactoryInterface::class);
        $propertyMetadataFactory->method('create')->willReturn($property);
        $accessor = new PropertyMetadataAccessor($this->createStub(PropertyNameCollectionFactoryInterface::class), $propertyMetadataFactory);
        $enricher = new ApiPropertySchemaEnricher($accessor, $this->createStub(ResourceClassResolverInterface::class));

        return $enricher->enrich(
            new PropertySchema(\stdClass::class, 'values', Type::array(Type::int()), $schema, false),
            new Configuration(context: [ConfigurationFactory::CONTEXT_VERSION => Schema::VERSION_JSON_SCHEMA]),
            new SchemaDocument(),
        );
    }
}
