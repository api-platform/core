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

namespace ApiPlatform\Tests\Validator\Metadata\Resource\Factory;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use ApiPlatform\Metadata\Property\Factory\PropertyNameCollectionFactoryInterface;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Resource\Factory\ParameterResourceMetadataCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\State\Util\ParameterParserTrait;
use ApiPlatform\Validator\Metadata\Resource\Factory\ParameterValidationResourceMetadataCollectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class ExactFilterParameterValidationTest extends TestCase
{
    use ParameterParserTrait;

    #[DataProvider('provideParameters')]
    public function testValidatesEachValue(QueryParameter $parameter, string $query, bool $valid): void
    {
        $decorated = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $decorated->method('create')->willReturn(new ResourceMetadataCollection(\stdClass::class, [
            new ApiResource(operations: [
                'get_collection' => new GetCollection(class: \stdClass::class, parameters: ['version' => $parameter]),
            ]),
        ]));
        $properties = $this->createStub(PropertyMetadataFactoryInterface::class);
        $properties->method('create')->willReturn(new ApiProperty());
        $factory = new ParameterResourceMetadataCollectionFactory(
            $this->createStub(PropertyNameCollectionFactoryInterface::class),
            $properties,
            $decorated,
        );
        $resource = (new ParameterValidationResourceMetadataCollectionFactory($factory))->create(\stdClass::class);
        $parameter = $resource->getOperation('get_collection')->getParameters()->get('version');

        parse_str($query, $values);
        $value = $this->extractParameterValues($parameter, $values);
        $violations = Validation::createValidator()->validate($value, $parameter->getConstraints());
        self::assertSame($valid, 0 === \count($violations), (string) $violations);
    }

    public static function provideParameters(): iterable
    {
        $parameter = new QueryParameter(schema: ['type' => 'integer', 'minimum' => 1], filter: new ExactFilter(), property: 'version');
        yield 'valid scalar' => [$parameter, 'version=1', true];
        yield 'invalid scalar' => [$parameter, 'version=0', false];
        yield 'valid list' => [$parameter, 'version[]=1&version[]=2', true];
        yield 'invalid list member' => [$parameter, 'version[]=1&version[]=0', false];
        $choice = $parameter->withSchema(['type' => 'string', 'enum' => ['a', 'b']]);
        yield 'valid choices' => [$choice, 'version[]=a&version[]=b', true];
        yield 'invalid choice' => [$choice, 'version[]=a&version[]=c', false];
    }
}
